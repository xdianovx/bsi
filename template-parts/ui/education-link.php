<?php
/**
 * Акцентная ссылка на раздел «Образование за рубежом».
 * Клик уходит целью education_header_click в Метрику (js/main.js).
 *
 * @var array $args ['placement' => 'header' | 'mobile-menu']
 */
$placement = $args['placement'] ?? 'header';
?>
<a href="<?= esc_url(home_url('/obrazovanie-za-rubezhom/')) ?>"
   class="promo-link promo-link--<?= esc_attr($placement) ?> js-education-link"
   data-placement="<?= esc_attr($placement) ?>">
  <span class="promo-link__icons">
    <span class="promo-link__icon promo-link__icon--study"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21.42 10.922a1 1 0 0 0-.019-1.838L12.83 5.18a2 2 0 0 0-1.66 0L2.6 9.08a1 1 0 0 0 0 1.832l8.57 3.908a2 2 0 0 0 1.66 0z"/><path d="M22 10v6"/><path d="M6 12.5V16a6 3 0 0 0 12 0v-3.5"/></svg></span>
    <span class="promo-link__icon promo-link__icon--world"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20"/><path d="M2 12h20"/></svg></span>
    <span class="promo-link__icon promo-link__icon--book"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 7v14"/><path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z"/></svg></span>
  </span>
  <span>Образование за рубежом</span>
</a>
