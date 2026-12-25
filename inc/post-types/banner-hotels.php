<?php

add_action('init', 'register_post_type_banner_hotels');

function register_post_type_banner_hotels()
{
  $labels = [
    'name' => 'Баннеры страницы «Отели»',
    'singular_name' => 'Баннер страницы «Отели»',
    'menu_name' => 'Баннеры страницы «Отели»',
    'add_new' => 'Добавить баннер',
    'add_new_item' => 'Добавить баннер',
    'edit_item' => 'Редактировать баннер',
    'new_item' => 'Новый баннер',
    'view_item' => 'Просмотреть баннер',
    'search_items' => 'Искать баннеры',
    'not_found' => 'Баннеры не найдены',
    'not_found_in_trash' => 'В корзине баннеров нет',
    'all_items' => 'Баннеры «Отели»',
  ];

  $args = [
    'labels' => $labels,
    'public' => false,
    'show_ui' => true,
    'show_in_menu' => 'sections',
    'show_in_rest' => false,
    'menu_position' => 24,
    'menu_icon' => 'dashicons-format-image',
    'supports' => ['title'],
    'has_archive' => false,
    'rewrite' => false,
    'publicly_queryable' => false,
    'query_var' => true,
  ];

  register_post_type('banner_hotels', $args);
}
