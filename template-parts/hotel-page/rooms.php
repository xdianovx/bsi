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

/* Подтверждение и срок предложения чаще всего одинаковы у всех номеров отеля.
   Общее показываем один раз под заголовком блока, на карточках — только отличия. */
$common = bsi_hotel_view_rooms_common($rooms);

$has_offers = (bool) $filters['dates'];
/* Только явный отказ хаба: null значит «ещё не проверяли», и перелёт доступен. */
$no_flights = ($view['flights_available'] ?? null) === false;
$hotel_booking = (string) ($view['booking_url'] ?? '');
$hotel_id = (int) ($view['id'] ?? 0);

$common_confirmation = bsi_hotel_view_confirmation_label($common['confirmation']);

/* Заезд и выезд отеля — для панели «О номере». */
$check_times = array_values(array_filter($view['facts'] ?? [], static fn(array $fact): bool => in_array($fact['label'], ['Заезд', 'Выезд'], true)));
$photo_icon = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21"/></svg>';
$guests_icon = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 4v16"/><path d="M2 8h18a2 2 0 0 1 2 2v10"/><path d="M2 17h20"/><path d="M6 8v9"/></svg>';
$bed_icon = '<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M2 4v16"/><path d="M2 8h18a2 2 0 0 1 2 2v10"/><path d="M2 17h20"/><path d="M6 8v9"/></svg>';
?>

<section class="hp-rooms" id="hotel-rooms">
  <div class="container hp-container hp-rooms__inner">
    <div class="hp-rooms__head">
      <h2 class="hp-rooms__title">Выбрать даты</h2>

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
            data-flight-min="<?= (int) ($view['flight_min_nights'] ?? 0); ?>">
        <div class="hp-search__row">
          <?php /* Поле календаря (flatpickr) показывает JS. Без JS — список
                   известных дат, тот же вид поля. */ ?>
          <div class="hp-search__field hp-search__field--date js-hotel-range-field" hidden>
            <span class="hp-search__label">Даты</span>
            <span class="hp-search__control">
              <input class="hp-search__date js-hotel-range" type="text" readonly placeholder="Заезд – выезд">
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

          <div class="hp-search__field hp-search__field--guests js-hotel-select">
            <span class="hp-search__label">Гости</span>
            <span class="hp-search__control">
              <button type="button" class="hp-search__date js-hotel-select-toggle"><span class="hp-search__value js-hotel-guests-label">2 взрослых</span></button>
              <svg class="hp-search__icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
              <div class="hp-search__panel hp-search__panel--guests">
                <div class="hp-search__guest">
                  <span>Взрослые</span>
                  <span class="ui-stepper hp-search__stepper">
                    <button type="button" class="ui-stepper__btn js-hotel-guest-step" data-guest="adults" data-step="-1">−</button>
                    <span class="hp-search__guest-value js-hotel-guest-value" data-guest="adults">2</span>
                    <button type="button" class="ui-stepper__btn js-hotel-guest-step" data-guest="adults" data-step="1">+</button>
                  </span>
                </div>
                <div class="hp-search__guest">
                  <span>Дети</span>
                  <span class="ui-stepper hp-search__stepper">
                    <button type="button" class="ui-stepper__btn js-hotel-guest-step" data-guest="children" data-step="-1">−</button>
                    <span class="hp-search__guest-value js-hotel-guest-value" data-guest="children">0</span>
                    <button type="button" class="ui-stepper__btn js-hotel-guest-step" data-guest="children" data-step="1">+</button>
                  </span>
                </div>
              </div>
            </span>
          </div>

          <?php if ($filters['meals']): ?>
            <div class="hp-search__field hp-search__field--meal js-hotel-select">
              <span class="hp-search__label">Питание</span>
              <span class="hp-search__control">
                <button type="button" class="hp-search__date js-hotel-select-toggle"><span class="hp-search__value js-hotel-meal-label">Любое питание</span></button>
                <svg class="hp-search__icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                <div class="hp-search__panel">
                  <button type="button" class="hp-search__option is-active js-hotel-meal" data-meal="">Любое питание</button>
                  <?php foreach ($filters['meals'] as $code => $label): ?>
                    <button type="button" class="hp-search__option js-hotel-meal" data-meal="<?= esc_attr($code); ?>"><?= esc_html($label); ?></button>
                  <?php endforeach; ?>
                </div>
              </span>
            </div>
          <?php endif; ?>

          <?php /* Вылет всегда из Москвы. Отель с перелётом не продаётся — вариант погашен. */ ?>
          <div class="hp-search__field hp-search__field--flight">
            <span class="hp-search__label">Перелёт</span>
            <div class="ui-segment">
              <button type="button" class="ui-segment__item is-active js-hotel-flight" data-flight="">Без перелёта</button>
              <button type="button" class="ui-segment__item js-hotel-flight" data-flight="1"<?= $no_flights ? ' disabled' : ''; ?>>С перелётом</button>
            </div>
          </div>
        </div>

        <p class="hp-search__hint js-hotel-hint"<?= $no_flights ? '' : ' hidden'; ?>>С перелётом этот отель не продаётся</p>

        <?php /* Сброс возвращает ближайший заезд, три ночи и любое питание —
                 то, с чем страница открывается. Без JS его нет. */ ?>
        <div class="hp-search__foot">
          <button class="hp-search__reset js-hotel-reset" type="button" hidden>Сбросить</button>
        </div>
      </form>

      <p class="hp-rooms__found js-hotel-search-note"></p>

      <?php /* Нет вариантов или хаб не ответил: текст и кнопки ставит JS. */ ?>
      <div class="hp-card hp-rooms__message js-hotel-message" hidden>
        <b class="hp-rooms__message-title js-hotel-message-title"></b>
        <p class="hp-rooms__message-text js-hotel-message-text" hidden></p>
        <div class="ui-choices js-hotel-message-actions"></div>
      </div>
    <?php endif; ?>

    <div class="hp-rooms__list js-hotel-rooms">
      <?php foreach ($rooms as $index => $room):
        $photo = $room['photos'][0]['url'] ?? '';
        $thumbs = array_slice($room['photos'], 1);
        $confirmation = bsi_hotel_view_room_confirmation($room);
        $confirmation_label = bsi_hotel_view_confirmation_label($confirmation);
        $deals = bsi_hotel_view_room_deals($room);
        $show_early = $deals['early_booking'] && !$common['early_booking'];
        $descr = trim(wp_strip_all_tags($room['description_html'] ?? ''));
        $guests_label = $room['max_total']
          ? 'до ' . (int) $room['max_total'] . ' ' . bsi_plural_ru((int) $room['max_total'], 'гостя', 'гостей', 'гостей')
            . ($room['max_children'] ? ', дети до ' . (int) $room['max_children'] : '')
          : '';
        ?>
        <article class="hp-card hp-room<?= $index >= $rooms_visible ? ' is-hidden' : ''; ?>" data-room="<?= esc_attr($room['id']); ?>">
          <?php /* Фото номера с бейджем «N фото». Все снимки — в просмотрщике
                   и в панели «О номере». */ ?>
          <div class="hp-room__media">
            <?php if ($photo): ?>
              <a class="hp-room__photo"
                 href="<?= esc_url($photo); ?>"
                 data-fancybox="room-<?= esc_attr($room['id']); ?>">
                <img src="<?= esc_url($photo); ?>" alt="<?= esc_attr($room['name']); ?>" loading="lazy" decoding="async">
                <?php if (count($room['photos']) > 1): ?>
                  <span class="hp-room__photo-count"><?= $photo_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- статичная иконка ?><?= count($room['photos']); ?> фото</span>
                <?php endif; ?>
              </a>
              <?php foreach ($thumbs as $hidden): ?>
                <a class="hp-room__thumb-hidden" href="<?= esc_url($hidden['url']); ?>" data-fancybox="room-<?= esc_attr($room['id']); ?>"></a>
              <?php endforeach; ?>
            <?php else: ?>
              <span class="hp-room__photo hp-room__photo--empty"><?= $bed_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- статичная иконка ?></span>
            <?php endif; ?>
          </div>

          <div class="hp-room__body">
            <div class="hp-room__info">
              <?php /* Название тоже открывает «О номере», без эффекта наведения. */ ?>
              <h3 class="hp-room__title js-room-about"><?= esc_html($room['name']); ?></h3>

              <?php if ($guests_label !== ''): ?>
                <div class="hp-room__guests">
                  <span class="hp-room__label">Размещение гостей</span>
                  <span class="hp-room__guests-value"><?= $guests_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- статичная иконка ?><?= esc_html($guests_label); ?></span>
                </div>
              <?php endif; ?>

              <?php if (($confirmation_label !== '' && $confirmation !== $common['confirmation'] && $confirmation === 'instant') || $show_early): ?>
                <ul class="hp-room__meta">
                  <?php if ($confirmation === 'instant' && $confirmation !== $common['confirmation']): ?>
                    <li class="hp-room__chip hp-room__chip--instant">
                      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></svg>
                      <?= esc_html($confirmation_label); ?>
                    </li>
                  <?php endif; ?>
                  <?php if ($show_early): ?>
                    <li class="hp-room__chip">Раннее бронирование</li>
                  <?php endif; ?>
                </ul>
              <?php endif; ?>
            </div>

            <?php /* Низ карточки: «О номере» открывает боковую панель, рядом — площадь. Вид — в панели. */ ?>
            <div class="hp-room__foot">
              <button type="button" class="hp-room__about js-room-about">
                О номере
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
              </button>
              <?php if (!empty($room['area'])): ?>
                <span class="hp-room__chip"><?= esc_html((string) $room['area']); ?> м²</span>
              <?php endif; ?>
            </div>
          </div>

          <?php /* Содержимое панели «О номере» — JS переносит его в .hp-drawer. */ ?>
          <template class="js-room-about-content">
            <?php if ($room['photos']): ?>
              <div class="hp-drawer__gallery">
                <div class="hp-drawer__track js-drawer-track">
                  <?php foreach ($room['photos'] as $room_photo): ?>
                    <img class="hp-drawer__slide" src="<?= esc_url($room_photo['url']); ?>" alt="<?= esc_attr($room['name']); ?>" loading="lazy" decoding="async">
                  <?php endforeach; ?>
                </div>
                <?php if (count($room['photos']) > 1): ?>
                  <button type="button" class="hp-drawer__nav hp-drawer__nav--prev js-drawer-prev"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg></button>
                  <button type="button" class="hp-drawer__nav hp-drawer__nav--next js-drawer-next"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg></button>
                  <span class="hp-drawer__count js-drawer-count">1 / <?= count($room['photos']); ?></span>
                <?php endif; ?>
              </div>
            <?php endif; ?>

            <div class="hp-drawer__card">
              <h3 class="hp-drawer__name"><?= esc_html($room['name']); ?></h3>
              <?php if ($descr !== ''): ?>
                <?php /* Длинное описание свёрнуто до 5 строк; кнопку JS показывает, только если текст не влез. */ ?>
                <div class="hp-drawer__text js-drawer-text"><?= $room['description_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- экранировано в view.php ?></div>
                <button type="button" class="hp-drawer__more js-drawer-more" hidden>Читать полностью</button>
              <?php endif; ?>
              <?php if (!empty($room['area'])): ?>
                <p class="hp-drawer__area">Площадь: <?= esc_html((string) $room['area']); ?> м²</p>
              <?php endif; ?>
              <?php if ($check_times): ?>
                <ul class="hp-drawer__times">
                  <?php foreach ($check_times as $time): ?>
                    <li class="hp-drawer__time">
                      <span class="hp-drawer__time-label"><?= esc_html($time['label']); ?></span>
                      <b><?= esc_html($time['value']); ?></b>
                    </li>
                  <?php endforeach; ?>
                </ul>
              <?php endif; ?>
            </div>

            <div class="hp-drawer__card">
              <h3 class="hp-drawer__name">Настройки номера</h3>
              <dl class="hp-drawer__props">
                <?php if ($guests_label !== ''): ?>
                  <dt>Размещение гостей</dt>
                  <dd><?= esc_html($guests_label); ?></dd>
                <?php endif; ?>
                <?php if ($room['meals']): ?>
                  <dt>Питание</dt>
                  <?php /* JS заменяет список выбором тарифа с доплатой — по строкам карточки. */ ?>
                  <dd class="js-drawer-meals"><?= esc_html(implode(', ', array_unique(array_column($room['meals'], 'label')))); ?></dd>
                <?php endif; ?>
                <?php if ($confirmation_label !== ''): ?>
                  <dt>Подтверждение</dt>
                  <dd><?= esc_html($confirmation_label); ?></dd>
                <?php endif; ?>
                <?php if (!empty($room['view'])): ?>
                  <dt>Вид</dt>
                  <dd><?= esc_html($room['view']); ?></dd>
                <?php endif; ?>
              </dl>

              <?php if (!empty($room['amenities'])): ?>
                <ul class="hp-drawer__amenities">
                  <?php foreach ($room['amenities'] as $amenity): ?>
                    <li class="hp-tag">
                      <?php if ($amenity['icon']): ?>
                        <img class="hp-tag__icon" src="<?= esc_url($amenity['icon']); ?>" alt="" loading="lazy" decoding="async">
                      <?php endif; ?>
                      <?= esc_html($amenity['name']); ?>
                    </li>
                  <?php endforeach; ?>
                </ul>
              <?php endif; ?>
            </div>
          </template>

          <div class="hp-room__aside">
            <span class="hp-room__label">Питание</span>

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

            <?php
            /* Итог выбранного тарифа: крупно над кнопкой. JS обновляет при выборе. */
            $first_offer = $room['meals'][0]['price_from'] ?? $room['price_from'];
            ?>
            <?php if ($first_offer): ?>
              <div class="hp-room__total">
                <span class="hp-room__sums">
                  <b class="hp-room__sum js-room-total"><?= esc_html(bsi_hotel_view_price($first_offer)); ?></b>
                  <span class="hp-room__original js-room-original"><?= esc_html(bsi_hotel_view_price_original($first_offer)); ?></span>
                </span>
                <span class="hp-room__when js-room-when">за ночь</span>
              </div>
            <?php endif; ?>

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
    /* Питание каждого номера: пока хаб считает заезд, витрина рисует строки
       тарифов без цен. Цена ночи тут не годится: она выглядела бы как итог. */
    $payload = array_map(static fn(array $room): array => [
      'id' => $room['id'],
      'meals' => array_map(static fn(array $meal): array => [
        'code' => $meal['code'],
        'label' => $meal['label'],
        'placement_label' => $meal['placement_label'],
      ], $room['meals']),
    ], $rooms);
    ?>
    <script type="application/json" class="js-hotel-offers"><?= wp_json_encode($payload); ?></script>
  </div>

  <?php /* Боковая панель «О номере»: содержимое берётся из <template> карточки. */ ?>
  <div class="hp-drawer js-room-drawer" hidden>
    <div class="hp-drawer__overlay js-drawer-close"></div>
    <aside class="hp-drawer__panel">
      <div class="hp-drawer__head">
        <b class="hp-drawer__title">О номере</b>
        <button type="button" class="hp-drawer__close js-drawer-close">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
        </button>
      </div>
      <div class="hp-drawer__body js-drawer-body"></div>
      <?php /* Низ панели: выбранный в карточке тариф и бронь — кнопка жмёт кнопку карточки. */ ?>
      <div class="hp-drawer__foot js-drawer-foot">
        <span class="hp-drawer__price">
          <b class="js-drawer-sum"></b>
          <span class="js-drawer-when"></span>
        </span>
        <button type="button" class="btn btn-accent hp-drawer__cta js-drawer-cta">Забронировать</button>
      </div>
    </aside>
  </div>
</section>
