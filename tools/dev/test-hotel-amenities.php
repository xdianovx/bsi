<?php

/**
 * Проверка удобств и расстояний отеля без WordPress и без запросов к хабу.
 * Запуск: php tools/dev/test-hotel-amenities.php
 */

if (PHP_SAPI !== 'cli') {
  exit;
}

define('ABSPATH', __DIR__);

function esc_html($value): string { return htmlspecialchars((string) $value, ENT_QUOTES); }
function esc_url($value): string { return (string) $value; }
function add_action(...$args): void {}
function add_filter(...$args): void {}

$theme = dirname(__DIR__, 2);
require $theme . '/inc/hotels-api/functions.php';
require $theme . '/inc/hotel-page/view.php';

$failed = 0;
$check = static function (string $title, $expected, $actual) use (&$failed): void {
  $ok = $expected === $actual;
  $failed += $ok ? 0 : 1;
  echo ($ok ? 'ок      ' : 'ОШИБКА  ') . $title . PHP_EOL;
  if (!$ok) {
    echo '  ждали: ' . json_encode($expected, JSON_UNESCAPED_UNICODE) . PHP_EOL . '  вышло: ' . json_encode($actual, JSON_UNESCAPED_UNICODE) . PHP_EOL;
  }
};

$render = static function (array $groups) use ($theme): string {
  $args = ['view' => ['amenity_groups' => $groups]];
  ob_start();
  (static function (string $file, array $args): void { include $file; })($theme . '/template-parts/hotel-page/amenities.php', $args);
  return trim((string) ob_get_clean());
};

// Группировка: порядок и состав как пришли, незнакомая категория выводится сама.
$hotel = ['amenity_groups' => [
  ['name' => 'Новая категория', 'slug' => 'novaya', 'icon' => 'https://example.test/a.svg', 'items' => [['name' => 'Яхта', 'icon' => null], ['name' => 'Аквапарк', 'icon' => null]]],
  ['name' => 'Без иконки', 'slug' => 'bez', 'icon' => null, 'items' => [['name' => 'Лифт', 'icon' => null]]],
  ['name' => 'Пустая', 'slug' => 'pusto', 'icon' => null, 'items' => []],
]];
$groups = bsi_hotel_view_api_amenity_groups($hotel);
$check('порядок категорий, пустая пропущена', ['Новая категория', 'Без иконки'], array_column($groups, 'name'));
$check('порядок удобств', ['Яхта', 'Аквапарк'], $groups[0]['items']);

$html = $render($groups);
$check('новая категория на странице', true, str_contains($html, 'Новая категория'));
$check('картинка только у категории с иконкой', 1, substr_count($html, '<img'));
$check('нет пустого src', false, str_contains($html, 'src=""'));

// Пустой список: блока нет.
$check('нет удобств — нет групп', [], bsi_hotel_view_api_amenity_groups([]));
$check('amenity_groups = null', [], bsi_hotel_view_api_amenity_groups(['amenity_groups' => null]));
$check('нет удобств — нет блока', '', $render([]));

// Иконка значка: своя, категории, нет обеих.
$check('своя иконка', 'own.svg', bsi_hotels_api_amenity_icon(['icon' => 'own.svg', 'group' => ['icon' => 'group.svg']]));
$check('иконка категории', 'group.svg', bsi_hotels_api_amenity_icon(['icon' => null, 'group' => ['icon' => 'group.svg']]));
$check('нет обеих иконок', '', bsi_hotels_api_amenity_icon(['icon' => null, 'group' => null]));

// Фильтр: без отелей и без слага не показываем, пустую категорию тоже.
$filter = bsi_hotels_api_normalize_amenity_groups([
  ['name' => 'А', 'slug' => 'a', 'icon' => null, 'items' => [['slug' => 'basseyn', 'name' => 'Бассейн', 'hotels' => 5], ['slug' => 'nol', 'name' => 'Ноль', 'hotels' => 0], ['slug' => null, 'name' => 'Без слага', 'hotels' => 3]]],
  ['name' => 'Б', 'slug' => 'b', 'icon' => null, 'items' => [['slug' => 'nol-2', 'name' => 'Ноль', 'hotels' => 0]]],
]);
$check('категории фильтра', ['А'], array_column($filter, 'name'));
$check('удобства фильтра', ['basseyn'], array_column($filter[0]['items'], 'slug'));
$check('неизвестный слаг отброшен', ['basseyn'], bsi_hotels_api_known_amenities(['net-takogo', 'basseyn'], $filter));
$check('справочник не пришёл — слаги целы', ['basseyn'], bsi_hotels_api_known_amenities(['basseyn'], []));

// Расстояния: плитка на тип места, внутри места от ближнего к дальнему.
$fact = static fn(string $group, string $name, int $m): array => ['group' => $group, 'name' => $name, 'label' => $group, 'value' => $m . ' м', 'meters' => $m, 'icon' => ''];
$places = bsi_hotel_view_distance_groups([$fact('Пляж', 'Дальний', 900), $fact('Аэропорт', 'Пхукет', 500), $fact('Пляж', 'Ближний', 100)]);
$check('группы расстояний', ['Пляж', 'Аэропорт'], array_column($places, 'title'));
$check('места от ближнего', ['Ближний', 'Дальний'], array_column($places[0]['items'], 'name'));
$check('нет расстояний', [], bsi_hotel_view_distance_groups([]));

// Названия отелей: капс приводим к обычному виду, сокращения не трогаем.
foreach ([
  'AMIANA RESORT CAM RANH' => 'Amiana Resort Cam Ranh',
  'THE RITZ-CARLTON KOH SAMUI' => 'The Ritz-Carlton Koh Samui',
  'ACE OF HUA HIN RESORT' => 'Ace of Hua Hin Resort',
  '7Q PATONG BEACH HOTEL' => '7Q Patong Beach Hotel',
  'JW MARRIOTT PHUKET' => 'JW Marriott Phuket',
  'InterContinental Doha Beach & SPA' => 'InterContinental Doha Beach & Spa',
  'The Plaza Doha, LXR Hotels & Resorts' => 'The Plaza Doha, LXR Hotels & Resorts',
  'VIP Hotel Doha' => 'VIP Hotel Doha',
  'voco Bali Seminyak' => 'voco Bali Seminyak',
] as $raw => $want) {
  $check('название ' . $raw, $want, bsi_hotels_api_name_case($raw));
}

echo $failed ? "Не прошло: $failed" . PHP_EOL : 'Все проверки прошли' . PHP_EOL;
exit($failed ? 1 : 0);
