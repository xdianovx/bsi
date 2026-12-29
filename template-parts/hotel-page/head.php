<?php

/**
 * Шапка страницы отеля — две белые карточки в ряд: слева сам отель (2/3),
 * справа виджет Tripadvisor (1/3).
 *
 * Карточка отеля делится на две колонки:
 * - слева «кто и где»: звёзды и статус, название, место, адрес, описание,
 *   удобства плашками внизу;
 * - справа 260px «главное о месте и бронь»: факты с иконками, цена, кнопка.
 *
 * Эталон — DESIGN.md, раздел «Страница отеля».
 *
 * @var array $args ['view' => view-модель, см. inc/hotel-page/view.php]
 */

$view = $args['view'] ?? [];
if (!$view) {
  return;
}

$stars = (int) $view['stars'];
$tags_limit = 6;
$amenities = bsi_hotel_view_popular_amenities($view['amenities'], $tags_limit);
$amenities_rest = count($view['amenities']) - count($amenities);
$teaser = bsi_hotel_view_teaser($view);
?>

<section class="hp-head">
  <div class="container hp-container hp-head__layout">
    <div class="hp-card hp-head__card">
      <div class="hp-head__main">
        <div class="hp-head__intro">
          <?php if ($stars || !empty($view['instant_price_from'])): ?>
            <div class="hp-head__status">
              <?php if ($stars): ?>
                <span class="hp-head__stars" title="<?= (int) $stars; ?> из 5">
                  <?php for ($i = 1; $i <= $stars; $i++): ?>
                    <svg class="hp-head__star" width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.123 2.123 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.123 2.123 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.122 2.122 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.122 2.122 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.122 2.122 0 0 0 1.597-1.16z"/></svg>
                  <?php endfor; ?>
                </span>
              <?php endif; ?>

              <?php if (!empty($view['instant_price_from'])): ?>
                <span class="hp-head__instant">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 14a1 1 0 0 1-.78-1.63l9.9-10.2a.5.5 0 0 1 .86.46l-1.92 6.02A1 1 0 0 0 13 10h7a1 1 0 0 1 .78 1.63l-9.9 10.2a.5.5 0 0 1-.86-.46l1.92-6.02A1 1 0 0 0 11 14z"/></svg>
                  Мгновенное подтверждение
                </span>
              <?php endif; ?>
            </div>
          <?php endif; ?>

          <h1 class="hp-head__title"><?= esc_html($view['name']); ?></h1>
        </div>

        <?php if ($view['place'] || $view['address'] !== ''): ?>
          <div class="hp-head__where">
            <?php if ($view['place']): ?>
              <p class="hp-head__place">
                <?php if ($view['flag']): ?>
                  <img class="hp-head__flag" src="<?= esc_url($view['flag']); ?>" alt="" loading="lazy" decoding="async">
                <?php endif; ?>
                <?php
                $chunks = [];
                foreach ($view['place'] as $index => $place) {
                  $label = esc_html($place['label']);
                  $chunk = $place['url'] ? '<a href="' . esc_url($place['url']) . '">' . $label . '</a>' : $label;
                  /* Страна и регион — основная строка, район — уточнение серым. */
                  $chunks[] = $index < 2
                    ? $chunk
                    : '<span class="hp-head__district">· ' . $chunk . '</span>';
                }
                echo implode(', ', array_slice($chunks, 0, 2)) . (count($chunks) > 2 ? ' ' . implode(' ', array_slice($chunks, 2)) : '');
                ?>
              </p>
            <?php endif; ?>

            <?php if ($view['address'] !== '' || $view['map']): ?>
              <p class="hp-head__address">
                <?= esc_html($view['address']); ?>
                <?php if ($view['map']): ?>
                  <?= $view['address'] !== '' ? '·' : ''; ?> <a href="#hotel-location">На карте</a>
                <?php endif; ?>
              </p>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <?php if ($teaser['text'] !== ''): ?>
          <div class="hp-head__about">
            <p class="hp-head__excerpt"><?= esc_html($teaser['text']); ?></p>
            <?php if ($teaser['more']): ?>
              <a class="hp-head__about-link" href="#hotel-about">Полное описание</a>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <?php if ($amenities): ?>
          <ul class="hp-head__tags">
            <?php foreach ($amenities as $amenity): ?>
              <li class="hp-tag">
                <?php if (!empty($amenity['icon'])): ?>
                  <img class="hp-tag__icon" src="<?= esc_url($amenity['icon']); ?>" alt="" loading="lazy">
                <?php endif; ?>
                <?= esc_html($amenity['name']); ?>
              </li>
            <?php endforeach; ?>
            <?php if ($amenities_rest > 0): ?>
              <li class="hp-head__tags-more"><a href="#hotel-amenities">Ещё <?= (int) $amenities_rest; ?></a></li>
            <?php endif; ?>
          </ul>
        <?php endif; ?>
      </div>

      <div class="hp-head__aside">
        <?php /* Ключевые факты: пляж, аэропорт, центр, ремонт (bsi_hotel_view_api_highlights()). */ ?>
        <?php if (!empty($view['highlights'])): ?>
          <ul class="hp-head__facts">
            <?php foreach ($view['highlights'] as $item): ?>
              <li class="hp-head__fact">
                <img class="hp-head__fact-icon" src="<?= esc_url($item['icon']); ?>" alt="" width="20" height="20">
                <span><?= esc_html(trim($item['value'] . ' ' . $item['label'])); ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>

        <div class="hp-head__buy">
          <?php if ($view['price_from']): ?>
            <div class="hp-head__price-box">
              <span class="hp-head__price-label">Цена за ночь от</span>
              <b class="hp-head__price"><?= esc_html(bsi_hotel_view_price($view['price_from'])); ?></b>
            </div>
          <?php endif; ?>

          <?php /* Есть цены на даты — ведём к выбору номера: в ссылке отеля нет
                   ни дат, ни гостей, у оператора она открывает пустой поиск. */ ?>
          <?php if ($view['rooms'] && bsi_hotel_view_offer_filters($view['rooms'])['dates']): ?>
            <a class="btn btn-accent hp-head__cta" href="#hotel-rooms">Забронировать</a>
          <?php elseif ($view['booking']): ?>
            <?php /* Одна ссылка (хаб, или в WP заполнено одно поле) — просто
                     «Забронировать». Две (WP: тур с перелётом + отель без
                     перелёта) — текст кнопки из label, иначе кнопки одинаковые. */ ?>
            <?php $booking_multi = count($view['booking']) > 1; ?>
            <?php foreach ($view['booking'] as $booking): ?>
              <a class="btn btn-accent hp-head__cta"
                 href="<?= esc_url($booking['url']); ?>"
                 target="_blank"
                 rel="nofollow noopener"><?= esc_html($booking_multi ? $booking['label'] : 'Забронировать'); ?></a>
            <?php endforeach; ?>
          <?php elseif ($view['rooms']): ?>
            <a class="btn btn-accent hp-head__cta" href="#hotel-rooms">Забронировать</a>
          <?php else: ?>
            <a class="btn btn-accent hp-head__cta" href="#hotel-request">Уточнить цену</a>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <?php /* Виджет Tripadvisor — отдельная карточка справа от шапки: оценка,
             столбики, категории. Содержимое догружает js/modules/hotel-tripadvisor.js
             (только у отелей из хаба); пока ждём — скелетон, нет оценки — карточка убирается, шапка во всю ширину. */ ?>
    <?php if (($view['source'] ?? '') === 'api' && !empty($view['id'])): ?>
      <?php /* Скелетон держит место, пока хаб отвечает (до нескольких секунд). */ ?>
      <aside class="hp-card hp-ta-widget js-hotel-tripadvisor-widget" data-hotel="<?= (int) $view['id']; ?>">
        <div class="hp-ta-skeleton">
          <span class="ui-skeleton hp-ta-skeleton__top"></span>
          <?php for ($i = 0; $i < 5; $i++): ?>
            <span class="ui-skeleton hp-ta-skeleton__line"></span>
          <?php endfor; ?>
          <span class="ui-skeleton hp-ta-skeleton__grid"></span>
        </div>
      </aside>
    <?php endif; ?>
  </div>

  <?php /* Мобилка: панель внизу экрана — даты из фильтра номеров (тап открывает
           календарь) и цена «от» на эти даты. JS обновляет её вместе с фильтром
           и прячет, пока на экране карточки номеров. */ ?>
  <?php if ($view['price_from'] && ($view['rooms'] || $view['booking'])): ?>
    <div class="hp-buybar js-hotel-buybar">
      <span class="hp-buybar__info">
        <button type="button" class="hp-buybar__dates js-buybar-dates">Выбрать даты</button>
        <b class="hp-buybar__price js-buybar-price">за ночь от <?= esc_html(bsi_hotel_view_price($view['price_from'])); ?></b>
      </span>
      <a class="btn btn-accent" href="<?= $view['rooms'] ? '#hotel-rooms' : esc_url($view['booking'][0]['url']); ?>">Выбрать номер</a>
    </div>
  <?php endif; ?>
</section>
