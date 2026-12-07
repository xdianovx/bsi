<?php

/**
 * Номера и тарифы — главный блок страницы.
 *
 * Блок лежит прямо на сером фоне страницы, без белой подложки: заголовок,
 * фильтр и карточки номеров — отдельные белые карточки (DESIGN.md, «Страница
 * отеля»). Цепочку «серый → белый → серый» не делаем.
 *
 * Цены считает хаб: по календарю мы знаем стоимость ночи, а точную сумму
 * заезда и ссылку брони с датами отдаёт `/v1/hotels/{id}/quote` — до него
 * страница ходит через `bsi_hotels_api_quote` (inc/requests/ajax-hotels-api-quote.php).
 * Фильтр, тарифы, ленту дат и «Показать ещё» оживляет js/modules/hotel-offers.js.
 *
 * Без JS остаётся серверная выдача: варианты питания с ценой за ночь.
 *
 * @var array $args ['view' => view-модель]
 */

$view = $args['view'] ?? [];
$rooms = $view['rooms'] ?? [];

if (!$rooms) {
  return;
}

$filters = bsi_hotel_view_offer_filters($rooms);
$default_date = $filters['dates'][0] ?? '';

/* Три ночи — минимальная длительность, которую хаб считает своими ставками,
   без похода к поставщику. С неё и начинаем. */
$default_nights = 3;

/* Сразу видно столько номеров, остальные — по «Показать ещё». */
$rooms_visible = 4;

/* Дат в ленте номера сразу видно столько, остальные — по «Ещё N дат». */
$days_visible = 10;

/* Подтверждение и срок предложения чаще всего одинаковы у всех номеров отеля.
   Общее показываем один раз под заголовком блока, на карточках — только отличия. */
$common = bsi_hotel_view_rooms_common($rooms);

$has_offers = (bool) $filters['dates'];
$hotel_booking = (string) ($view['booking_url'] ?? '');
$hotel_id = (int) ($view['id'] ?? 0);

/* Календарь подписывает каждый день ценой за ночь и числом свободных номеров.
   Дни, которых здесь нет, не заняты — про них хаб ещё не спрашивал, поэтому
   витрина оставляет их доступными и считает цену по клику. */
$calendar = [];
foreach ($rooms as $room) {
  foreach ($room['availability']['days'] as $day) {
    $date = $day['date'];
    $amount = (float) $day['price']['amount'];

    if (!isset($calendar[$date]) || $amount < $calendar[$date]['amount']) {
      $calendar[$date] = [
        'amount' => $amount,
        'price' => bsi_hotel_view_price($day['price']),
        'rooms' => $day['rooms'],
      ];
    }
  }
}
ksort($calendar);

$calendar_data = [];
foreach ($calendar as $date => $entry) {
  $calendar_data[$date] = ['price' => $entry['price'], 'rooms' => $entry['rooms']];
}

$common_confirmation = bsi_hotel_view_confirmation_label($common['confirmation']);

$bed_icon = '<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M2 4v16"/><path d="M2 8h18a2 2 0 0 1 2 2v10"/><path d="M2 17h20"/><path d="M6 8v9"/></svg>';
?>

<section class="hp-rooms" id="hotel-rooms">
  <div class="container hp-container hp-rooms__inner">
    <div class="hp-rooms__head">
      <h2 class="hp-rooms__title">Номера и цены</h2>

      <?php if ($common['early_booking']): ?>
        <ul class="hp-rooms__terms">
          <?php if ($common['early_booking']): ?>
            <li class="hp-badge hp-badge--deal">Раннее бронирование</li>
          <?php endif; ?>
        </ul>
      <?php endif; ?>
    </div>

    <?php if ($has_offers): ?>
      <form class="hp-card hp-search js-hotel-search"
            data-hotel="<?= esc_attr((string) $hotel_id); ?>"
            data-default-date="<?= esc_attr($default_date); ?>"
            data-default-nights="<?= esc_attr((string) $default_nights); ?>"
            data-prices="<?= esc_attr(wp_json_encode($calendar_data)); ?>">
        <div class="hp-search__row">
          <?php /* Поле календаря (flatpickr) показывает JS. Без JS — список
                   известных дат, тот же вид поля. */ ?>
          <div class="hp-search__field hp-search__field--date js-hotel-range-field" hidden>
            <span class="hp-search__label">Заезд</span>
            <span class="hp-search__control">
              <input class="hp-search__date js-hotel-range" type="text" readonly placeholder="Выберите дату">
              <svg class="hp-search__icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/></svg>
            </span>
          </div>

          <label class="hp-search__field hp-search__field--date js-hotel-date-field">
            <span class="hp-search__label">Заезд</span>
            <select class="hp-search__date js-hotel-date" name="date">
              <?php foreach ($filters['dates'] as $date): ?>
                <option value="<?= esc_attr($date); ?>" <?php selected($date, $default_date); ?>>
                  <?= esc_html(bsi_hotel_view_date_label($date)); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>

          <div class="hp-search__field hp-search__field--nights">
            <span class="hp-search__label">Ночей</span>
            <span class="ui-stepper hp-search__stepper">
              <button type="button" class="ui-stepper__btn js-hotel-nights-step" data-step="-1">−</button>
              <input class="hp-search__nights js-hotel-nights" type="text" name="nights" value="<?= (int) $default_nights; ?>" readonly>
              <span class="hp-search__nights-label js-hotel-nights-label"><?= esc_html(bsi_hotel_view_nights_label($default_nights)); ?></span>
              <button type="button" class="ui-stepper__btn js-hotel-nights-step" data-step="1">+</button>
            </span>
          </div>

          <?php if ($filters['meals']): ?>
            <div class="hp-search__field hp-search__field--meal">
              <span class="hp-search__label">Питание</span>
              <div class="hp-search__meals">
                <button type="button" class="ui-choice hp-search__meal is-active js-hotel-meal" data-meal="">
                  <span class="ui-choice__label">Любое</span>
                </button>
                <?php foreach ($filters['meals'] as $code => $label): ?>
                  <button type="button" class="ui-choice hp-search__meal js-hotel-meal" data-meal="<?= esc_attr($code); ?>">
                    <span class="ui-choice__label"><?= esc_html($label); ?></span>
                  </button>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endif; ?>
        </div>

        <?php /* Сброс возвращает ближайший заезд, три ночи и любое питание —
                 то, с чем страница открывается. Без JS его нет. */ ?>
        <div class="hp-search__foot">
          <button class="hp-search__reset js-hotel-reset" type="button" hidden>Сбросить</button>
        </div>
      </form>

      <p class="hp-rooms__found js-hotel-search-note"></p>
    <?php endif; ?>

    <div class="hp-rooms__list js-hotel-rooms">
      <?php foreach ($rooms as $index => $room):
        $photo = $room['photos'][0]['url'] ?? '';
        $thumbs = array_slice($room['photos'], 1);
        $days = $room['availability']['days'] ?? [];
        $confirmation = bsi_hotel_view_room_confirmation($room);
        $confirmation_label = bsi_hotel_view_confirmation_label($confirmation);
        $deals = bsi_hotel_view_room_deals($room);
        $show_early = $deals['early_booking'] && !$common['early_booking'];
        $descr = trim(wp_strip_all_tags($room['description_html'] ?? ''));
        $has_more = $descr !== '' || !empty($room['amenities']);
        ?>
        <article class="hp-card hp-room<?= $index >= $rooms_visible ? ' is-hidden' : ''; ?>" data-room="<?= esc_attr($room['id']); ?>">
          <?php /* Фото: крупный снимок и до трёх миниатюр под ним. Остальные
                   снимки открываются в галерее с любой миниатюры. */ ?>
          <div class="hp-room__media">
            <?php if ($photo): ?>
              <a class="hp-room__photo"
                 href="<?= esc_url($photo); ?>"
                 data-fancybox="room-<?= esc_attr($room['id']); ?>">
                <img src="<?= esc_url($photo); ?>" alt="<?= esc_attr($room['name']); ?>" loading="lazy" decoding="async">
                <?php if (count($room['photos']) > 1): ?>
                  <span class="hp-room__photo-count"><?= count($room['photos']); ?> фото</span>
                <?php endif; ?>
              </a>
            <?php else: ?>
              <span class="hp-room__photo hp-room__photo--empty"><?= $bed_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- статичная иконка ?></span>
            <?php endif; ?>

            <?php if ($thumbs): ?>
              <ul class="hp-room__thumbs">
                <?php foreach (array_slice($thumbs, 0, 3) as $thumb_index => $thumb): ?>
                  <?php $rest = ($thumb_index === 2) ? count($thumbs) - 2 : 0; ?>
                  <li class="hp-room__thumb">
                    <a href="<?= esc_url($thumb['url']); ?>" data-fancybox="room-<?= esc_attr($room['id']); ?>">
                      <img src="<?= esc_url($thumb['url']); ?>" alt="<?= esc_attr($room['name']); ?>" loading="lazy" decoding="async">
                      <?php if ($rest > 1): ?>
                        <span class="hp-room__thumb-rest">+<?= (int) $rest; ?></span>
                      <?php endif; ?>
                    </a>
                  </li>
                <?php endforeach; ?>

                <?php /* Снимки сверх четвёртого в галерее есть, но плитки им не нужно. */ ?>
                <?php foreach (array_slice($thumbs, 3) as $hidden): ?>
                  <a class="hp-room__thumb-hidden" href="<?= esc_url($hidden['url']); ?>" data-fancybox="room-<?= esc_attr($room['id']); ?>"></a>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>
          </div>

          <div class="hp-room__body">
            <div class="hp-room__info">
              <h3 class="hp-room__title"><?= esc_html($room['name']); ?></h3>

              <ul class="hp-room__meta">
                <?php if ($room['max_total']): ?>
                  <li class="hp-room__chip">до <?= (int) $room['max_total']; ?> <?= esc_html(bsi_plural_ru((int) $room['max_total'], 'гостя', 'гостей', 'гостей')); ?></li>
                <?php endif; ?>
                <?php if ($room['max_children']): ?>
                  <li class="hp-room__chip">дети: до <?= (int) $room['max_children']; ?></li>
                <?php endif; ?>
                <?php if (!empty($room['view'])): ?>
                  <li class="hp-room__chip"><?= esc_html($room['view']); ?></li>
                <?php endif; ?>
                <?php if (!empty($room['area'])): ?>
                  <li class="hp-room__chip"><?= esc_html((string) $room['area']); ?> м²</li>
                <?php endif; ?>
                <?php if ($confirmation_label !== '' && $confirmation !== $common['confirmation'] && $confirmation === 'instant'): ?>
                  <li class="hp-room__chip hp-room__chip--instant">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>
                    <?= esc_html($confirmation_label); ?>
                  </li>
                <?php endif; ?>
                <?php if ($show_early): ?>
                  <li class="hp-room__chip">Раннее бронирование</li>
                <?php endif; ?>
              </ul>

              <?php if ($has_more): ?>
                <div class="hp-room__descr js-room-descr">
                  <?php if ($descr !== ''): ?>
                    <p class="hp-room__short"><?= esc_html(strtok($descr, "\n")); ?></p>
                  <?php endif; ?>
                  <button type="button" class="hp-room__more js-room-descr-toggle">Подробнее о номере</button>

                  <div class="hp-room__full">
                    <?php if ($descr !== ''): ?>
                      <div class="hp-room__full-text"><?= $room['description_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- экранировано в view.php ?></div>
                    <?php endif; ?>

                    <?php if (!empty($room['amenities'])): ?>
                      <ul class="hp-room__amenities">
                        <?php foreach ($room['amenities'] as $amenity): ?>
                          <li class="hp-room__amenity">
                            <?php if ($amenity['icon']): ?>
                              <img src="<?= esc_url($amenity['icon']); ?>" alt="" loading="lazy" decoding="async">
                            <?php endif; ?>
                            <?= esc_html($amenity['name']); ?>
                          </li>
                        <?php endforeach; ?>
                      </ul>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endif; ?>
            </div>

            <?php /* Лента дат заезда: цена за ночь на каждую дату из календаря
                     номера. Клик по дате — заезд на неё. */ ?>
            <?php if ($days): ?>
              <div class="hp-room__dates">
                <span class="hp-room__dates-title">Цена за ночь по датам заезда</span>

                <div class="hp-room__days js-room-days">
                  <?php foreach ($days as $day_index => $day): ?>
                    <button type="button"
                            class="hp-room__day js-room-day<?= $day['date'] === $default_date ? ' is-active' : ''; ?><?= $day_index >= $days_visible ? ' is-hidden' : ''; ?>"
                            data-date="<?= esc_attr($day['date']); ?>"
                            title="<?= esc_attr($day['label']); ?>">
                      <span><?= esc_html($day['day']); ?></span>
                      <span><?= esc_html(bsi_hotel_view_price($day['price'])); ?></span>
                    </button>
                  <?php endforeach; ?>

                  <?php if (count($days) > $days_visible): ?>
                    <?php $days_rest = count($days) - $days_visible; ?>
                    <button type="button" class="hp-room__days-more js-room-days-more">
                      Ещё <?= (int) $days_rest; ?> <?= esc_html(bsi_plural_ru($days_rest, 'дата', 'даты', 'дат')); ?>
                    </button>
                  <?php endif; ?>
                </div>
              </div>
            <?php endif; ?>
          </div>

          <div class="hp-room__aside">
            <span class="hp-room__when js-room-when"><?= esc_html(bsi_hotel_view_nights_label($default_nights)); ?><?= $default_date !== '' ? ' · с ' . esc_html(wp_date('j F', strtotime($default_date))) : ''; ?></span>

            <div class="hp-room__offers js-room-offers">
              <?php if ($room['meals']): ?>
                <?php foreach ($room['meals'] as $meal_index => $meal): ?>
                  <div class="hp-offer<?= $meal_index === 0 ? ' is-active' : ''; ?>">
                    <span class="hp-offer__radio"></span>
                    <span class="hp-offer__terms">
                      <span class="hp-offer__meal"><?= esc_html($meal['label']); ?></span>
                      <?php if ($meal['placement_label'] !== ''): ?>
                        <span class="hp-offer__placement"><?= esc_html($meal['placement_label']); ?></span>
                      <?php endif; ?>
                    </span>
                    <?php if ($meal['price_from']): ?>
                      <span class="hp-offer__price"><?= esc_html(bsi_hotel_view_price($meal['price_from'])); ?></span>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>
              <?php elseif ($room['price_from']): ?>
                <div class="hp-offer is-active">
                  <span class="hp-offer__radio"></span>
                  <span class="hp-offer__terms">
                    <span class="hp-offer__meal">Размещение в номере</span>
                  </span>
                  <span class="hp-offer__price"><?= esc_html(bsi_hotel_view_price($room['price_from'])); ?></span>
                </div>
              <?php else: ?>
                <p class="hp-room__empty">Цены уточняются</p>
              <?php endif; ?>
            </div>

            <?php /* Одна кнопка на номер: у тарифов своей ссылки хаб не даёт,
                     а ссылка отеля ведёт в Само на тот же отель. */ ?>
            <?php $room_booking = $room['booking_url'] !== '' ? $room['booking_url'] : $hotel_booking; ?>
            <?php if ($room_booking !== ''): ?>
              <a class="btn btn-accent hp-room__cta"
                 href="<?= esc_url($room_booking); ?>"
                 target="_blank"
                 rel="nofollow noopener">Забронировать</a>
            <?php else: ?>
              <button class="btn btn-accent hp-room__cta js-hotel-room-request" type="button">Забронировать</button>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>

    <?php if (count($rooms) > $rooms_visible): ?>
      <?php $rooms_rest = count($rooms) - $rooms_visible; ?>
      <button type="button" class="btn btn-white hp-rooms__more js-hotel-rooms-more">
        Показать ещё <?= (int) $rooms_rest; ?> <?= esc_html(bsi_plural_ru($rooms_rest, 'номер', 'номера', 'номеров')); ?>
      </button>
    <?php endif; ?>

    <?php
    /* Питание и календарь каждого номера: по ним витрина рисует цены сразу,
       не дожидаясь расчёта заезда, и предлагает ближайшие свободные даты,
       когда на выбранную мест нет. */
    $payload = array_map(static fn(array $room): array => [
      'id' => $room['id'],
      'meals' => array_map(static fn(array $meal): array => [
        'code' => $meal['code'],
        'label' => $meal['label'],
        'placement_label' => $meal['placement_label'],
        'price' => $meal['price_from'] ? bsi_hotel_view_price($meal['price_from']) : '',
      ], $room['meals']),
      'days' => array_map(static fn(array $day): array => [
        'date' => $day['date'],
        'price' => bsi_hotel_view_price($day['price']),
      ], $room['availability']['days'] ?? []),
    ], $rooms);
    ?>
    <script type="application/json" class="js-hotel-offers"><?= wp_json_encode($payload); ?></script>
  </div>
</section>
