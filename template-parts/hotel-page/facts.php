<?php

/**
 * «Важно знать»: заезд, выезд, сведения о здании и правила заселения плитками.
 * Расстояния — в distances.php.
 *
 * @var array $args ['view' => view-модель]
 */

$view = $args['view'] ?? [];
$facts = bsi_hotel_view_facts_of($view['facts'] ?? [], 'note');
$policies = $view['policies'] ?? [];

if (!$facts && !$policies) {
  return;
}
?>

<section class="hp-section hp-facts" id="hotel-facts">
  <div class="container hp-container">
    <div class="hp-card hp-section__card">
      <h2 class="hp-section__title">Важно знать</h2>

      <?php /* Плитки «подпись сверху — значение снизу». Правила заселения
               (животные, дети и т.п.) — такими же плитками в той же сетке. */ ?>
      <ul class="hp-facts__list">
        <?php foreach ($facts as $fact): ?>
          <li class="hp-facts__item">
            <span class="hp-facts__label"><?= esc_html($fact['label']); ?></span>
            <span class="hp-facts__value"><?= esc_html($fact['value']); ?></span>
          </li>
        <?php endforeach; ?>

        <?php foreach ($policies as $policy): ?>
          <?php
          $policy_value = $policy['allowed'] === null ? '' : ($policy['allowed'] ? 'Можно' : 'Нельзя');
          if ($policy['text'] !== '') {
            $policy_value = trim($policy_value . ($policy_value !== '' ? '. ' : '') . $policy['text']);
          }
          ?>
          <li class="hp-facts__item<?= $policy['text'] !== '' ? ' hp-facts__item--wide' : ''; ?>">
            <span class="hp-facts__label"><?= esc_html($policy['title']); ?></span>
            <span class="hp-facts__value"><?= esc_html($policy_value); ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</section>
