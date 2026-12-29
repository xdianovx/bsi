<?php
/**
 * Нижняя планка панели фильтров. Только на телефоне: там панель закрывает выдачу.
 *
 * Отдельным файлом, потому что при отборе меняется лишь она: сама панель
 * остаётся на странице (js/modules/ajax/hotels-api-catalog.js).
 *
 * @var string $args['action'] адрес каталога с учётом курорта
 * @var bool   $args['active'] выбран ли хоть один фильтр
 * @var int    $args['total']  сколько отелей нашлось
 */

$total = (int) ($args['total'] ?? 0);
?>
<div class="hotels-filters__bar">
  <?php if (!empty($args['active'])): ?>
    <a class="btn btn-gray hotels-filters__reset" href="<?= esc_url((string) ($args['action'] ?? '')); ?>">Сбросить</a>
  <?php endif; ?>
  <button class="btn btn-accent hotels-filters__show js-hotels-filters-close" type="button">
    <?= $total ? 'Показать ' . $total . ' ' . esc_html(bsi_plural_ru($total, 'отель', 'отеля', 'отелей')) : 'Отелей не нашлось'; ?>
  </button>
</div>
