<?php

/**
 * Секция «Отзывы об отеле» внизу страницы отеля из хаба.
 *
 * Каркас: заголовок, выбор языка и скелетон на месте отзывов. Секция убирается,
 * если виджет в шапке (head.php) не получил оценку; отзывы js/modules/hotel-tripadvisor.js
 * грузит, когда секция подъезжает к экрану или по «Читать отзывы» в виджете.
 *
 * @var array $args ['view' => view-модель]
 */

$view = $args['view'] ?? [];

if (!BSI_HOTEL_REVIEWS_ENABLED || ($view['source'] ?? '') !== 'api' || empty($view['id'])) {
  return;
}
?>

<section class="hp-section hp-reviews js-hotel-tripadvisor" id="hotel-reviews"
  data-hotel="<?= (int) $view['id']; ?>">
  <div class="container hp-container">
    <div class="hp-card hp-section__card">
    <div class="hp-reviews__head">
      <h2 class="hp-section__title">Отзывы об отеле</h2>
      <div class="ui-choices">
        <button type="button" class="ui-choice is-active js-hotel-tripadvisor-lang" data-lang="ru">
          <span class="ui-choice__label">На русском</span>
        </button>
        <button type="button" class="ui-choice js-hotel-tripadvisor-lang" data-lang="en">
          <span class="ui-choice__label">На английском</span>
        </button>
      </div>
    </div>

    <div class="hp-reviews__body js-hotel-tripadvisor-reviews">
      <div class="hp-reviews__list">
        <?php for ($i = 0; $i < 3; $i++): ?>
          <span class="ui-skeleton hp-ta-skeleton__review"></span>
        <?php endfor; ?>
      </div>
    </div>
  </div>
  </div>
</section>
