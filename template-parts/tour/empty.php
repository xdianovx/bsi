<?php
/**
 * Каталог туров: по фильтрам ничего не нашлось.
 *
 *   get_template_part('template-parts/tour/empty', null, ['title' => '…', 'request_title' => 'Туры в Китай']);
 */

$empty_title = (string) ($args['title'] ?? 'Туров по этим фильтрам нет');
$request_title = (string) ($args['request_title'] ?? 'Подбор тура');
?>

<div class="tour-empty">
  <h2 class="tour-empty__title"><?= esc_html($empty_title); ?></h2>
  <div class="tour-empty__actions">
    <button type="button" class="btn btn-gray sm" data-tours-reset>Сбросить фильтры</button>
    <button type="button" class="btn btn-accent sm js-tour-booking-btn"
      data-tour-title="<?= esc_attr($request_title); ?>">Оставить заявку</button>
  </div>
</div>
