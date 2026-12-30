<?php
/**
 * Карточка тура — строка каталога.
 *
 *   get_template_part('template-parts/tour/card-row', null, ['post_id' => $tour_id]);
 *
 * Все строки берутся из полей тура в админке; пустое поле — строки нет.
 * Стили — scss/page/tour.scss, витрина — ui.html, макет — Figma «Страна — туры».
 */

$post_id = isset($args['post_id']) ? (int) $args['post_id'] : (int) get_the_ID();
if (!$post_id) {
  return;
}

$has_acf = function_exists('get_field');

$link = get_permalink($post_id);
$title = get_the_title($post_id);
$duration = $has_acf ? trim((string) get_field('tour_duration', $post_id)) : '';
$route = $has_acf ? trim((string) get_field('tour_route', $post_id)) : '';
$booking_url = $has_acf ? trim((string) get_field('tour_booking_url', $post_id)) : '';
$included = bsi_tour_included_line($post_id);
$checkin = bsi_tour_checkin_dates($post_id);

/* Фото: обложка, иначе первый снимок галереи */
$image_id = (int) get_post_thumbnail_id($post_id);
if (!$image_id && $has_acf) {
  $first_photo = ((array) get_field('tour_gallery', $post_id))[0] ?? null;
  $image_id = is_array($first_photo) ? (int) ($first_photo['ID'] ?? 0) : 0;
}

/* Локация: главная страна с флагом, остальные страны через запятую */
$country_id = bsi_get_tour_primary_country_id($post_id);
$other_countries = [];
foreach (bsi_get_tour_country_entries($post_id) as $entry) {
  if ($entry['id'] !== $country_id) {
    $other_countries[] = ['label' => $entry['title']];
  }
}

$types = get_the_terms($post_id, 'tour_type');
$type_names = is_array($types) ? implode(', ', wp_list_pluck($types, 'name')) : '';

/* На десктопе три даты, на мобилке две — у «Ещё N» два счётчика */
$dates = $checkin['text'] === '' ? $checkin['dates'] : [];
$dates_total = count($dates);

/* Цена из кеша Само или из поля «Цена от»; нет ни там, ни там — дозагрузит priceLoader.js */
$price = bsi_tour_price_plain($post_id);
$price_pending = $price === '' && $booking_url !== '';
$can_book = $booking_url !== '';
?>

<article class="tour-card-row">

  <a class="tour-card-row__poster" href="<?= esc_url($link); ?>">
    <?php if ($image_id): ?>
      <?= bsi_picture($image_id, 'medium_large', [
        'class' => 'tour-card-row__img',
        'alt' => $title,
        'loading' => 'lazy',
        'decoding' => 'async',
        'sizes' => '(max-width: 768px) 100vw, 288px',
      ], '(max-width: 768px) 100vw, 288px'); ?>
    <?php endif; ?>
  </a>

  <div class="tour-card-row__content">

    <div class="tour-card-row__location">
      <?php get_template_part('template-parts/ui/location-line', null, [
        'country_id' => $country_id,
        'parts' => $other_countries,
        'class' => 'tour-card-row__country',
        'link' => false,
      ]); ?>
      <?php if ($type_names !== ''): ?>
        <span class="tour-card-row__type"><?= esc_html($type_names); ?></span>
      <?php endif; ?>
    </div>

    <h3 class="tour-card-row__title"><a href="<?= esc_url($link); ?>"><?= esc_html($title); ?></a></h3>

    <?php if ($duration !== '' || $route !== '' || $included !== ''): ?>
      <ul class="tour-card-row__facts">
        <?php if ($duration !== ''): ?>
          <li class="tour-card-row__fact">
            <svg class="tour-card-row__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M8 2v4M16 2v4M3 10h18"/><rect width="18" height="18" x="3" y="4" rx="2"/></svg>
            <span><?= esc_html($duration); ?></span>
          </li>
        <?php endif; ?>
        <?php if ($route !== ''): ?>
          <li class="tour-card-row__fact">
            <svg class="tour-card-row__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="6" cy="19" r="3"/><path d="M9 19h8.5a3.5 3.5 0 0 0 0-7h-11a3.5 3.5 0 0 1 0-7H15"/><circle cx="18" cy="5" r="3"/></svg>
            <span><?= esc_html($route); ?></span>
          </li>
        <?php endif; ?>
        <?php if ($included !== ''): ?>
          <li class="tour-card-row__fact">
            <svg class="tour-card-row__icon tour-card-row__icon--included" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
            <span><?= esc_html($included); ?></span>
          </li>
        <?php endif; ?>
      </ul>
    <?php endif; ?>

    <?php if ($checkin['text'] !== ''): ?>
      <div class="tour-card-row__dates">
        <span class="tour-card-row__date"><?= esc_html($checkin['text']); ?></span>
      </div>
    <?php elseif ($dates_total): ?>
      <div class="tour-card-row__dates">
        <?php foreach (array_slice($dates, 0, 3) as $date): ?>
          <span class="tour-card-row__date"><?= esc_html($date->format('d.m.Y')); ?></span>
        <?php endforeach; ?>
        <?php if ($dates_total > 3): ?>
          <span class="tour-card-row__more tour-card-row__more--desktop">ещё <?= (int) ($dates_total - 3); ?></span>
        <?php endif; ?>
        <?php if ($dates_total > 2): ?>
          <span class="tour-card-row__more tour-card-row__more--mobile">ещё <?= (int) ($dates_total - 2); ?></span>
        <?php endif; ?>
      </div>
    <?php endif; ?>

  </div>

  <div class="tour-card-row__actions">
    <div class="tour-card-row__price">
      <span class="tour-card-row__price-value<?= $price === '' && !$price_pending ? ' is-request' : ''; ?>"<?php if ($can_book): ?> data-tour-price data-price-plain data-tour-id="<?= (int) $post_id; ?>"<?= $price !== '' ? ' data-price-loaded' : ''; ?><?php endif; ?>><?= esc_html($price !== '' ? $price : ($price_pending ? 'Загружаем…' : 'Цена по запросу')); ?></span>
      <?php if ($price !== '' || $price_pending): ?>
        <span class="tour-card-row__price-note" data-tour-price-note<?= $price_pending ? ' hidden' : ''; ?>>за человека</span>
      <?php endif; ?>
    </div>

    <?php if ($can_book): ?>
      <a class="btn btn-accent sm tour-card-row__book" href="<?= esc_url($booking_url); ?>" target="_blank"
        rel="nofollow noopener">Выбрать дату</a>
    <?php else: ?>
      <?php /* Онлайн-брони нет: модалка заявки, а где она не подключена — страница тура */ ?>
      <a class="btn btn-accent sm tour-card-row__book js-tour-booking-btn" href="<?= esc_url($link); ?>"
        data-tour-id="<?= (int) $post_id; ?>" data-tour-title="<?= esc_attr($title); ?>"
        data-tour-price="<?= esc_attr($price); ?>">Оставить заявку</a>
    <?php endif; ?>
  </div>

</article>
