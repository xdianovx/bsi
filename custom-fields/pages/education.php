<?php

add_action('acf/init', function () {
  if (!function_exists('acf_add_local_field_group'))
    return;

  acf_add_local_field_group([
    'key' => 'group_education_page_banners',
    'title' => 'Баннеры на странице каталога',
    'fields' => [
      [
        'key' => 'field_education_page_banners',
        'label' => 'Баннеры',
        'name' => 'education_page_banners',
        'type' => 'repeater',
        'layout' => 'block',
        'button_label' => 'Добавить баннер',
        'sub_fields' => [
          [
            'key' => 'field_edu_banner_is_active',
            'label' => 'Показывать баннер',
            'name' => 'edu_banner_is_active',
            'type' => 'true_false',
            'ui' => 1,
            'default_value' => 1,
            'wrapper' => ['width' => '20'],
          ],
          [
            'key' => 'field_edu_banner_link',
            'label' => 'Ссылка',
            'name' => 'edu_banner_link',
            'type' => 'url',
            'wrapper' => ['width' => '40'],
          ],
          [
            'key' => 'field_edu_banner_target',
            'label' => 'Открывать в новом окне',
            'name' => 'edu_banner_target',
            'type' => 'true_false',
            'ui' => 1,
            'default_value' => 1,
            'wrapper' => ['width' => '40'],
          ],
          [
            'key' => 'field_edu_banner_image_desktop',
            'label' => 'Десктоп',
            'name' => 'edu_banner_image_desktop',
            'type' => 'image',
            'return_format' => 'array',
            'preview_size' => 'large',
            'library' => 'all',
            'wrapper' => ['width' => '50'],
          ],
          [
            'key' => 'field_edu_banner_image_mobile',
            'label' => 'Мобильный',
            'name' => 'edu_banner_image_mobile',
            'type' => 'image',
            'return_format' => 'array',
            'preview_size' => 'medium',
            'library' => 'all',
            'wrapper' => ['width' => '50'],
          ],
        ],
      ],
    ],
    'location' => [
      [
        [
          'param' => 'page_template',
          'operator' => '==',
          'value' => 'page-education.php',
        ],
      ],
    ],
  ]);

  acf_add_local_field_group([
    'key' => 'group_education_page_priority',
    'title' => 'Первые в каталоге',
    'menu_order' => -1,
    'fields' => [
      [
        'key' => 'field_education_catalog_priority',
        'label' => 'Школы',
        'name' => 'education_catalog_priority',
        'type' => 'relationship',
        'post_type' => ['education'],
        'post_status' => ['publish'],
        'filters' => ['search'],
        'elements' => ['featured_image'],
        'return_format' => 'id',
        'instructions' => 'Чтобы добавить школу, начните вводить её название в поиск и кликните по ней. Минус у школы — убрать из списка. При сортировке «По цене (возрастание)» эти школы идут первыми, между собой — тоже по цене. Другие сортировки список не учитывают.',
      ],
    ],
    'location' => [
      [
        [
          'param' => 'page_template',
          'operator' => '==',
          'value' => 'page-education.php',
        ],
      ],
    ],
  ]);
});

/**
 * «Первые в каталоге»: под названием школы — страна и цена «от».
 */
add_filter('acf/fields/relationship/result/key=field_education_catalog_priority', function ($text, $post) {
  $meta = [];

  $country_id = (int) get_post_meta($post->ID, 'education_country', true);
  if ($country_id) {
    $meta[] = get_the_title($country_id);
  }

  $price = function_exists('bsi_education_get_program_price_numeric_rub_from_post')
    ? bsi_education_get_program_price_numeric_rub_from_post((int) $post->ID)
    : 0;
  if ($price > 0) {
    $meta[] = 'от ' . number_format($price, 0, ',', ' ') . ' ₽';
  }

  // ACF отдаёт «<div class="thumbnail">…</div>Название»: оборачиваем название и подпись в один блок
  $thumb = '';
  $pos = strpos($text, '</div>');
  if ($pos !== false) {
    $thumb = substr($text, 0, $pos + 6);
    $text = substr($text, $pos + 6);
  }

  $meta_html = empty($meta) ? '' : '<span class="bsi-rel-meta">' . esc_html(implode(' · ', $meta)) . '</span>';

  $edit_url = admin_url('post.php?post=' . (int) $post->ID . '&action=edit');
  $meta_html .= '<a class="bsi-rel-edit" href="' . esc_url($edit_url) . '" target="_blank">Редактировать</a>';

  return $thumb . '<span class="bsi-rel-text">' . $text . $meta_html . '</span>';
}, 10, 2);

/**
 * «Первые в каталоге»: в левом списке прячем уже выбранные школы, оформляем строки.
 */
add_action('acf/input/admin_head', function () {
  ?>
  <style>
    .acf-field[data-name="education_catalog_priority"] .acf-relationship .list { height: 480px; }
    .acf-field[data-name="education_catalog_priority"] .acf-relationship .choices li:has(.acf-rel-item.disabled) { display: none; }
    /* Пока поиск пуст и страна не выбрана, список всех школ скрыт, выбранные — на всю ширину */
    .acf-field[data-name="education_catalog_priority"] .acf-relationship:has(input[data-filter="s"]:placeholder-shown):has(select[data-filter="country"] option[value=""]:checked) .choices { display: none; }
    .acf-field[data-name="education_catalog_priority"] .acf-relationship:has(input[data-filter="s"]:placeholder-shown):has(select[data-filter="country"] option[value=""]:checked) .values { width: 100%; }
    .acf-field[data-name="education_catalog_priority"] .acf-relationship:has(input[data-filter="s"]:placeholder-shown):has(select[data-filter="country"] option[value=""]:checked) .list { height: auto; max-height: 600px; }
    /* Строка школы: фото, название с подписью, кнопка удаления справа */
    .acf-field[data-name="education_catalog_priority"] .acf-relationship .list .acf-rel-item { display: flex; align-items: center; gap: 12px; padding: 8px 12px; border-bottom: 1px solid #f0f0f1; }
    .acf-field[data-name="education_catalog_priority"] .acf-relationship .list .acf-rel-item:hover,
    .acf-field[data-name="education_catalog_priority"] .acf-relationship .list .acf-rel-item.relationship-hover { background: #f6f7f7; color: inherit; }
    .acf-field[data-name="education_catalog_priority"] .acf-relationship .list .acf-rel-item .thumbnail,
    .acf-field[data-name="education_catalog_priority"] .acf-relationship .list .acf-rel-item:hover .thumbnail { flex: none; float: none; width: 72px; height: 72px; margin: 0; border-radius: 4px; overflow: hidden; background: #e0e0e0; }
    .acf-field[data-name="education_catalog_priority"] .acf-relationship .list .acf-rel-item .thumbnail img { width: 72px; height: 72px; max-width: none; max-height: none; object-fit: cover; }
    .acf-field[data-name="education_catalog_priority"] .bsi-rel-text { flex: 1; min-width: 0; line-height: 140%; }
    .acf-field[data-name="education_catalog_priority"] .bsi-rel-meta { display: block; margin-top: 2px; color: #757575; font-size: 12px; }
    .acf-field[data-name="education_catalog_priority"] .acf-relationship .selection .values .acf-icon { position: static; display: block; flex: none; }
    .acf-field[data-name="education_catalog_priority"] .bsi-rel-edit { display: inline-block; margin-top: 4px; font-size: 12px; }
    .acf-field[data-name="education_catalog_priority"] .acf-relationship .filters { display: flex; }
    .acf-field[data-name="education_catalog_priority"] .acf-relationship .filters .filter.-search { flex: 1; width: auto; }
    .acf-field[data-name="education_catalog_priority"] .acf-relationship .filters .filter.-country { flex: none; width: 260px; }
    .acf-field[data-name="education_catalog_priority"] .acf-relationship .filters .filter.-country select { width: 100%; }
  </style>

  <?php
});

/**
 * «Первые в каталоге»: фильтр по стране в выборке школ.
 */
add_filter('acf/fields/relationship/query/key=field_education_catalog_priority', function ($args) {
  $country_id = isset($_POST['country']) ? absint(wp_unslash($_POST['country'])) : 0;
  if ($country_id > 0) {
    $args['meta_query'] = [
      [
        'key' => 'education_country',
        'value' => $country_id,
        'compare' => '=',
      ],
    ];
  }
  $args['orderby'] = 'title';
  $args['order'] = 'ASC';

  return $args;
});

/**
 * «Первые в каталоге»: выпадающий список стран рядом с поиском,
 * клик по «Редактировать» не меняет выбор.
 */
add_action('acf/input/admin_footer', function () {
  global $wpdb;

  $country_ids = $wpdb->get_col(
    "SELECT DISTINCT pm.meta_value FROM {$wpdb->postmeta} pm
     INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
     WHERE pm.meta_key = 'education_country' AND p.post_type = 'education' AND p.post_status = 'publish' AND pm.meta_value <> ''"
  );

  $countries = [];
  foreach ($country_ids as $country_id) {
    $title = get_the_title((int) $country_id);
    if ($title !== '') {
      $countries[] = ['id' => (int) $country_id, 'title' => $title];
    }
  }
  usort($countries, fn($a, $b) => strcmp($a['title'], $b['title']));
  ?>
  <script>
    (function () {
      /* Клик по «Редактировать» только открывает школу, не добавляет и не убирает её из списка */
      document.addEventListener('click', function (e) {
        if (e.target.closest('[data-name="education_catalog_priority"] .bsi-rel-edit')) {
          e.stopPropagation();
        }
      }, true);

      if (!window.acf) {
        return;
      }

      var countries = <?php echo wp_json_encode($countries); ?>;

      acf.addAction('ready_field/key=field_education_catalog_priority', function (field) {
        var $filters = field.$control().find('.filters');
        if (!$filters.length || $filters.find('[data-filter="country"]').length) {
          return;
        }

        var $select = jQuery('<select data-filter="country"><option value="">Все страны</option></select>');
        countries.forEach(function (country) {
          $select.append(jQuery('<option>').val(String(country.id)).text(country.title));
        });

        $filters.append(jQuery('<div class="filter -country"></div>').append($select));
        $filters.find('input[data-filter="s"]').attr('placeholder', 'Поиск по названию');
      });

      acf.addFilter('relationship_ajax_data', function (data, field) {
        if (field.get('key') === 'field_education_catalog_priority') {
          data.country = field.get('country') || '';
        }
        return data;
      });
    })();
  </script>
  <?php
});
