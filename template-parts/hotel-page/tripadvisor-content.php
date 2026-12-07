<?php

/**
 * Части блока Tripadvisor. Рендерятся в AJAX-ответе
 * (inc/requests/ajax-hotels-api-tripadvisor.php):
 *   widget  — виджет в шапке под ценой (head.php): оценка, столбики,
 *             категории, «Читать отзывы» — прокрутка к #hotel-reviews;
 *   reviews — список отзывов в секции #hotel-reviews (tripadvisor.php).
 *
 * По правилам TripAdvisor: рядом с оценкой — их картинка-оценка и ссылка на
 * страницу отеля, у каждого отзыва — ссылка на оригинал.
 *
 * @var array $args ['tripadvisor' => bsi_hotels_api_tripadvisor_view(), 'part' => string, 'lang' => string]
 */

$ta = $args['tripadvisor'] ?? null;
$part = (string) ($args['part'] ?? 'widget');
$lang = (string) ($args['lang'] ?? 'ru');
if (!$ta) {
  return;
}

$rating = bsi_hotels_api_tripadvisor_rating($ta['rating']);
$count_label = $ta['count'] > 0
  ? number_format_i18n($ta['count']) . ' ' . bsi_plural_ru($ta['count'], 'отзыв', 'отзыва', 'отзывов')
  : 'Отзывы';
$bubbles_alt = 'Оценка ' . $rating . ' из 5 на Tripadvisor';
$grade = bsi_hotels_api_tripadvisor_grade($ta['rating']);
?>

<?php if ($part === 'widget'): ?>
  <div class="hp-ta-widget__top">
    <b class="hp-ta-widget__rating"><?= esc_html($rating); ?><span class="hp-ta-widget__max">/5</span></b>
    <div class="hp-ta-widget__meta">
      <b class="hp-ta-widget__grade"><?= esc_html($grade); ?></b>
      <?php if ($ta['rating_image'] !== ''): ?>
        <img class="hp-ta-widget__bubbles" src="<?= esc_url($ta['rating_image']); ?>" alt="<?= esc_attr($bubbles_alt); ?>">
      <?php endif; ?>
      <?php /* Ссылка на страницу отеля на TripAdvisor обязательна по их правилам. */ ?>
      <a class="hp-ta-widget__count" href="<?= esc_url($ta['url']); ?>" target="_blank" rel="noopener nofollow"><?= esc_html($count_label . ' на Tripadvisor'); ?></a>
    </div>
  </div>

  <?php if ($ta['breakdown']): ?>
    <?php $breakdown_max = max(1, max(array_column($ta['breakdown'], 'count'))); ?>
    <ul class="hp-ta-widget__breakdown">
      <?php foreach ($ta['breakdown'] as $row): ?>
        <li class="hp-ta-widget__breakdown-row">
          <span class="hp-ta-widget__name"><?= esc_html($row['name']); ?></span>
          <span class="hp-reviews__bar">
            <span class="hp-reviews__bar-fill" style="width: <?= esc_attr((string) round($row['count'] / $breakdown_max * 100)); ?>%"></span>
          </span>
          <span class="hp-ta-widget__num"><?= esc_html(number_format_i18n($row['count'])); ?></span>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>

  <?php if ($ta['subratings']): ?>
    <ul class="hp-ta-widget__subratings">
      <?php foreach ($ta['subratings'] as $sub): ?>
        <li class="hp-ta-widget__subrating">
          <span class="hp-ta-widget__name"><?= esc_html($sub['name']); ?></span>
          <b class="hp-ta-widget__num"><?= esc_html(bsi_hotels_api_tripadvisor_rating($sub['rating'])); ?></b>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>

  <a class="hp-ta-widget__read js-hotel-tripadvisor-read" href="#hotel-reviews">Читать отзывы</a>

<?php elseif ($part === 'reviews'): ?>
  <?php if ($ta['reviews']): ?>
    <ul class="hp-reviews__list">
      <?php foreach ($ta['reviews'] as $review): ?>
        <li class="hp-review">
          <?php if ($review['author'] !== ''): ?>
            <div class="hp-review__author">
              <?php if ($review['avatar'] !== ''): ?>
                <img class="hp-review__avatar" src="<?= esc_url($review['avatar']); ?>" alt="" loading="lazy">
              <?php endif; ?>
              <div class="hp-review__author-text">
                <b class="hp-review__author-name"><?= esc_html($review['author']); ?></b>
                <?php if ($review['author_location'] !== ''): ?>
                  <span class="hp-review__author-location"><?= esc_html($review['author_location']); ?></span>
                <?php endif; ?>
              </div>
            </div>
          <?php endif; ?>

          <div class="hp-review__rating">
            <span class="hp-review__dots" title="<?= esc_attr($review['rating'] . ' из 5'); ?>">
              <?php for ($i = 1; $i <= 5; $i++): ?>
                <i class="hp-review__dot<?= $i <= $review['rating'] ? ' is-filled' : ''; ?>"></i>
              <?php endfor; ?>
            </span>
            <?php if ($review['trip'] !== ''): ?>
              <span class="hp-review__trip"><?= esc_html($review['trip']); ?></span>
            <?php endif; ?>
          </div>

          <?php if ($review['title'] !== ''): ?>
            <b class="hp-review__title"><?= esc_html($review['title']); ?></b>
          <?php endif; ?>

          <p class="hp-review__text js-hotel-review-text"><?= esc_html($review['text']); ?></p>
          <?php if (mb_strlen($review['text']) > 280): ?>
            <button type="button" class="hp-review__expand js-hotel-review-expand">Читать полностью</button>
          <?php endif; ?>

          <?php if ($review['photos']): ?>
            <?php /* Фото — ссылки на CDN TripAdvisor, показываем как есть. */ ?>
            <div class="hp-review__photos">
              <?php foreach ($review['photos'] as $photo): ?>
                <a class="hp-review__photo" href="<?= esc_url($photo); ?>" data-fancybox="ta-review-<?= esc_attr(md5($review['url'])); ?>">
                  <img src="<?= esc_url($photo); ?>" alt="" loading="lazy">
                </a>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <div class="hp-review__meta">
            <span><?= esc_html($review['date']); ?></span>
            <a class="hp-review__link" href="<?= esc_url($review['url']); ?>" target="_blank" rel="noopener nofollow">Читать на Tripadvisor</a>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php else: ?>
    <?php /* Хаб предупреждает: отзывов на языке может не прийти, даже когда они есть. */ ?>
    <p class="hp-reviews__empty"><?= $lang === 'en' ? 'Свежих отзывов на английском нет.' : 'Свежих отзывов на русском нет.'; ?></p>
  <?php endif; ?>

  <?php /* TripAdvisor отдаёт не больше 5 последних отзывов на языке, остальные — у них. */ ?>
  <p class="hp-reviews__more-note">
    Здесь — последние отзывы.
    <a class="hp-review__link" href="<?= esc_url($ta['url']); ?>" target="_blank" rel="noopener nofollow">Все <?= esc_html($ta['count'] > 0 ? number_format_i18n($ta['count']) . ' ' : ''); ?>на Tripadvisor</a>
  </p>
<?php endif; ?>
