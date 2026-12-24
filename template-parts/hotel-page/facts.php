<?php

/**
 * Сведения об отеле списком «подпись — значение»: колонка в секции «Об отеле»
 * (sections.php). Состав — bsi_hotel_view_about_facts().
 *
 * @var array $args ['facts' => строки]
 */

$facts = $args['facts'] ?? [];

if (!$facts) {
  return;
}
?>

<ul class="hp-facts__list">
  <?php foreach ($facts as $fact): ?>
    <li class="hp-facts__item<?= $fact['long'] ? ' hp-facts__item--long' : ''; ?>">
      <span class="hp-facts__label"><?= esc_html($fact['label']); ?></span>
      <span class="hp-facts__value"><?= esc_html($fact['value']); ?></span>
    </li>
  <?php endforeach; ?>
</ul>
