<?php
// Проверяем, нужно ли фильтровать по MICE (передается через get_template_part)
$filter_mice = isset($args['filter_mice']) ? $args['filter_mice'] : false;

// Если на странице MICE, фильтруем по ACF полю
$meta_query = [];
if ($filter_mice) {
  $meta_query[] = [
    'key' => 'show_on_mice_page',
    'value' => '1',
    'compare' => '='
  ];
}

$partners_args = [
  'post_type' => 'partner',
  'posts_per_page' => -1,
  'orderby' => 'date',
  'order' => 'DESC'
];

if (!empty($meta_query)) {
  $partners_args['meta_query'] = $meta_query;
}

$partners_page_link = get_post_type_archive_link('partner');
$partners_query = new WP_Query($partners_args);

$partners_section_id = isset($args['section_id']) ? trim((string) $args['section_id']) : '';
?>

<section class="partners-slider__section" <?php echo $partners_section_id !== '' ? 'id="' . esc_attr($partners_section_id) . '"' : ''; ?>>
  <div class="container">

    <div class="title-wrap">
      <div class="title-wrap__left">
        <h2 class="h2 partners-slider__title">Партнеры</h2>
      </div>


    </div>


    <?php if ($partners_query->have_posts()): ?>

      <div class="swiper partners-slider-slider">
        <div class="swiper-wrapper">
          <?php
          while ($partners_query->have_posts()):
            $partners_query->the_post();
            ?>
            <div class="swiper-slide">
              <div class="partner-card">

                <?php
                // width/height нужны, чтобы Swiper знал ширину слайда до загрузки картинки
                $partner_logo = wp_get_attachment_image_src(get_post_thumbnail_id(), 'full');
                if ($partner_logo): ?>
                  <img src="<?= esc_url($partner_logo[0]) ?>" width="<?= (int) $partner_logo[1] ?>" height="<?= (int) $partner_logo[2] ?>" alt="<?php the_title_attribute(); ?>">
                <?php endif; ?>
              </div>
            </div>

          <?php endwhile; ?>

        </div>
      </div>


      <?php wp_reset_postdata(); ?>
    <?php endif; ?>


  </div>
</section>