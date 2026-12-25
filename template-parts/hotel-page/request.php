<?php

/**
 * Заявка на отель: общая форма внизу страницы. Заявка на конкретный номер идёт
 * через модалку template-parts/hotel-page/request-modal.php (подключается здесь же).
 * Обработчик — inc/requests/ajax-hotel-request.php, JS — js/modules/forms/hotel-request-form.js.
 *
 * @var array $args ['view' => view-модель]
 */

$view = $args['view'] ?? [];
if (!$view) {
  return;
}

// Будни и бесплатный из регионов: первый и последний телефон шапки.
$phones = bsi_get_header_phones();
$phones = count($phones) > 2 ? [reset($phones), end($phones)] : $phones;
?>

<section class="hp-section hp-request" id="hotel-request">
  <div class="container hp-container">
    <div class="hp-card hp-section__card">
    <div class="hp-request__box">
      <h2 class="hp-section__title hp-request__title">Оставить заявку</h2>

      <div class="hp-request__contacts">
        <?php foreach ($phones as $phone): ?>
          <div class="hp-request__phone">
            <a class="hp-request__phone-link" href="<?= esc_attr($phone['href']); ?>"><?= esc_html($phone['phone']); ?></a>
            <span class="hp-request__phone-label"><?= esc_html($phone['label']); ?></span>
          </div>
        <?php endforeach; ?>
        <?php get_template_part('template-parts/ui/socials'); ?>
      </div>

      <div class="hp-request__done js-hotel-request-done" hidden>
        <h3 class="hp-request__done-title">Заявка отправлена</h3>
        <p class="hp-request__done-text">Перезвоним по номеру <span class="hp-request__done-phone js-hotel-request-done-phone"></span></p>
      </div>

      <form class="hp-request__form js-hotel-request-form" novalidate>
        <input type="hidden" name="action" value="hotel_request">
        <input type="hidden" name="hotel_title" value="<?= esc_attr($view['name']); ?>">
        <input type="hidden" name="page_url" class="js-form-page-url">
        <input type="hidden" name="room_name" class="js-form-room-name">
        <input type="hidden" name="offer_meal" class="js-form-offer-meal">
        <input type="hidden" name="offer_dates" class="js-form-offer-dates">
        <input type="hidden" name="offer_price" class="js-form-offer-price">

        <?php /* Даты и гости из фильтра номеров, заполняет JS. */ ?>
        <div class="hp-request__chosen js-hotel-request-chosen" hidden></div>

        <div class="form-row form-row-2">
          <div class="input-item input-item--stacked">
            <label for="hotel-request-name">Имя <span class="hp-request__req">*</span></label>
            <input type="text" id="hotel-request-name" name="name" required data-field="name" autocomplete="name" placeholder="Ваше имя">
            <span class="form-error js-field-error" data-error-for="name"></span>
          </div>

          <div class="input-item input-item--stacked">
            <label for="hotel-request-phone">Телефон <span class="hp-request__req">*</span></label>
            <input type="tel" id="hotel-request-phone" name="phone" class="js-phone-mask" required data-field="phone" autocomplete="tel" placeholder="+7 (___) ___-__-__">
            <span class="form-error js-field-error" data-error-for="phone"></span>
          </div>
        </div>

        <div class="input-item input-item--stacked">
          <label for="hotel-request-comment">Комментарий</label>
          <textarea id="hotel-request-comment" name="comment" rows="3" data-field="comment" placeholder="Даты, состав гостей, пожелания"></textarea>
          <span class="form-error js-field-error" data-error-for="comment"></span>
        </div>

        <?php bsi_render_privacy_consent_checkbox([
          'variant' => 'input-item',
          'checkbox_id' => 'hotel-request-privacy',
          'html_required' => true,
        ]); ?>

        <button class="btn btn-accent hp-request__submit" type="submit">Отправить заявку</button>

        <p class="form-status js-hotel-request-status"></p>
      </form>
    </div>
  </div>
  </div>
</section>

<?php get_template_part('template-parts/hotel-page/request-modal', null, ['view' => $view]); ?>
