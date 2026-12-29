<?php

if (!defined('_S_VERSION')) {
	define('_S_VERSION', '1.0.0');
}

// Регистрируем кастомные query параметры
add_filter('query_vars', function ($vars) {
	$vars[] = 'country';
	$vars[] = 'region';
	$vars[] = 'resort';
	$vars[] = 'tour_type';
	$vars[] = 'search';
	$vars[] = 'price_min';
	$vars[] = 'price_max';
	$vars[] = 'date_from';
	$vars[] = 'date_to';
	$vars[] = 'sort';
	$vars[] = 'view';
	$vars[] = 'per_page';
	return $vars;
});

// Временно: очистка кеша через URL
add_action('init', function () {
	if (isset($_GET['clear_price_cache']) && current_user_can('manage_options')) {
		global $wpdb;
		$deleted = $wpdb->query("DELETE FROM $wpdb->options WHERE option_name LIKE '_transient_bsi_cache_tour%'");
		wp_die("Очищено транзиентов: $deleted. <a href='" . home_url() . "'>На главную</a>");
	}
});

/**
 * Парсит строку координат "широта, долгота" (например "3.607725, 72.900417").
 * Возвращает ['lat' => float, 'lng' => float] или null при ошибке.
 *
 * Разделителем служит запятая, точка с запятой или пробел, дробная часть —
 * точка или запятая: координаты вставляют копипастом из разных карт, и раньше
 * всё, кроме "широта, долгота", молча давало null — поле заполнено, а карта
 * на странице не появлялась.
 */
function bsi_parse_map_coordinates($str)
{
	$str = trim((string) $str);
	if ($str === '') {
		return null;
	}

	/* Неразрывные пробелы из редактора и лишние внутренние пробелы. */
	$str = preg_replace('/[\x{00A0}\x{202F}\s]+/u', ' ', $str);
	$str = trim((string) $str);

	$number = '-?\d+(?:[.,]\d+)?';

	/* Десятичная запятая различима только там, где разделитель — не запятая:
	   "55,75 37,62". Иначе "55,75,37,62" распадается на четыре числа. */
	if (preg_match('/^(' . $number . ')\s*[;\s]\s*(' . $number . ')$/u', $str, $m)) {
		$raw_lat = $m[1];
		$raw_lng = $m[2];
	} elseif (preg_match('/^(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)$/u', $str, $m)) {
		$raw_lat = $m[1];
		$raw_lng = $m[2];
	} else {
		return null;
	}

	$lat = filter_var(str_replace(',', '.', $raw_lat), FILTER_VALIDATE_FLOAT);
	$lng = filter_var(str_replace(',', '.', $raw_lng), FILTER_VALIDATE_FLOAT);
	if ($lat === false || $lng === false || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
		return null;
	}
	return ['lat' => (float) $lat, 'lng' => (float) $lng];
}

/**
 * Версия файла темы для query string (md5 содержимого); если файла нет — _S_VERSION.
 * md5, а не filemtime: gulp (vinyl-fs) при сборке копирует mtime исходного
 * main.scss на итоговый файл, из-за чего mtime не меняется при правках партиалов.
 */
function bsi_asset_version(string $absolute_path): string
{
	return is_readable($absolute_path) ? substr(md5_file($absolute_path), 0, 12) : _S_VERSION;
}

function bsi_setup()
{
	load_theme_textdomain('bsi', get_template_directory() . '/languages');

	add_theme_support('automatic-feed-links');

	add_theme_support('title-tag');

	add_theme_support('post-thumbnails');

	function add_excerpt_to_pages()
	{
		add_post_type_support('page', 'excerpt');
	}
	add_action('init', 'add_excerpt_to_pages');

	register_nav_menus(
		array(
			'menu-1' => esc_html__('Primary', 'bsi'),
		)
	);

	add_theme_support(
		'html5',
		array(
			'search-form',
			'comment-form',
			'comment-list',
			'gallery',
			'caption',
			'style',
			'script',
		)
	);

	add_theme_support(
		'custom-background',
		apply_filters(
			'bsi_custom_background_args',
			array(
				'default-color' => 'ffffff',
				'default-image' => '',
			)
		)
	);

	add_theme_support('customize-selective-refresh-widgets');

	add_theme_support(
		'custom-logo',

	);
}
add_action('after_setup_theme', 'bsi_setup');

function bsi_content_width()
{
	$GLOBALS['content_width'] = apply_filters('bsi_content_width', 640);
}
add_action('after_setup_theme', 'bsi_content_width', 0);

function bsi_widgets_init()
{
	register_sidebar(
		array(
			'name' => esc_html__('Sidebar', 'bsi'),
			'id' => 'sidebar-1',
			'description' => esc_html__('Add widgets here.', 'bsi'),
			'before_widget' => '<section id="%1$s" class="widget %2$s">',
			'after_widget' => '</section>',
			'before_title' => '<h2 class="widget-title">',
			'after_title' => '</h2>',
		)
	);
}


add_action('widgets_init', 'bsi_widgets_init');

function bsi_scripts()
{
	$main_css_path = get_template_directory() . '/dist/css/main.min.css';
	$main_js_path = get_template_directory() . '/dist/js/main.min.js';

	wp_enqueue_style('main', get_template_directory_uri() . '/dist/css/main.min.css', [], bsi_asset_version($main_css_path));

	wp_enqueue_script('main', get_template_directory_uri() . '/dist/js/main.min.js', array(), bsi_asset_version($main_js_path), true);
	$recaptcha_site_key = function_exists('bsi_recaptcha_site_key') ? bsi_recaptcha_site_key() : '';
	$load_recaptcha = $recaptcha_site_key !== ''
		&& function_exists('bsi_recaptcha_enabled')
		&& bsi_recaptcha_enabled()
		&& function_exists('bsi_page_needs_recaptcha')
		&& bsi_page_needs_recaptcha();
	wp_localize_script('main', 'ajax', array(
		'url' => admin_url('admin-ajax.php'),
		'recaptchaSiteKey' => $load_recaptcha ? $recaptcha_site_key : '',
	));
	if ($load_recaptcha) {
		wp_enqueue_script(
			'google-recaptcha',
			'https://www.google.com/recaptcha/api.js?render=' . esc_attr($recaptcha_site_key),
			array(),
			null,
			true
		);
	}

	// Передаем данные модального окна предупреждения
	$maintenance_modal_show = function_exists('bsi_maintenance_modal_is_visible')
		? bsi_maintenance_modal_is_visible()
		: false;
	$maintenance_modal_message = get_field('maintenance_modal_message', 'option') ?: '';
	wp_localize_script('main', 'maintenanceModal', array(
		'enabled' => $maintenance_modal_show,
		'message' => $maintenance_modal_message,
	));

	if (is_singular() && comments_open() && get_option('thread_comments')) {
		wp_enqueue_script('comment-reply');
	}
}
add_action('wp_enqueue_scripts', 'bsi_scripts');

/**
 * Preload критических шрифтов Inter (топ-4 веса по частоте использования в CSS).
 * Только нормальное начертание — italic загружается браузером по требованию.
 * Приоритет 1 — выводим до wp_head(), чтобы браузер начал загрузку как можно раньше.
 */
function bsi_preload_fonts(): void
{
	$fonts_uri = get_template_directory_uri() . '/fonts/';
	// Preload форсирует загрузку до отрисовки, поэтому здесь только те
	// начертания, которыми набран первый экран. Остальные подтянет
	// @font-face по мере необходимости.
	$critical_fonts = [
		'Inter-Regular',
		'Inter-SemiBold',
	];

	foreach ($critical_fonts as $font) {
		printf(
			'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin="anonymous">' . "\n",
			esc_url($fonts_uri . $font . '.woff2')
		);
	}
}
add_action('wp_head', 'bsi_preload_fonts', 1);

// НЕ добавляем глобальный Referrer-Policy, так как bsistudy.ru требует referrer для обхода SSO

// Автоматически добавляем rel="noopener noreferrer" ко всем внешним ссылкам в контенте
// ИСКЛЮЧЕНИЕ: для bsistudy.ru НЕ добавляем noreferrer, так как сайт требует referrer для обхода SSO
function bsi_add_noreferrer_to_external_links($content)
{
	if (!is_admin()) {
		$site_url = parse_url(home_url());
		$site_host = !empty($site_url['host']) ? str_replace('www.', '', $site_url['host']) : '';
		$file_extensions_for_download = [
			'doc',
			'docx',
			'xls',
			'xlsx',
			'ppt',
			'pptx',
			'rtf',
			'txt',
			'zip',
			'rar',
		];

		$content = preg_replace_callback(
			'/<a\s+([^>]*href=["\']([^"\']*)["\'][^>]*)>/i',
			function ($matches) use ($site_host, $file_extensions_for_download) {
				$full_tag = $matches[0];
				$attributes = $matches[1];
				$href = $matches[2];

				// Пропускаем якорные ссылки, mailto, tel и javascript
				if (
					empty($href) ||
					strpos($href, '#') === 0 ||
					strpos($href, 'mailto:') === 0 ||
					strpos($href, 'tel:') === 0 ||
					strpos($href, 'javascript:') === 0
				) {
					return $full_tag;
				}

				// Автофикс: переводим ссылки bsigroup.ru с http на https,
				// чтобы браузер не блокировал mixed content/mixed download.
				if (preg_match('#^http://(www\.)?bsigroup\.ru/#i', $href)) {
					$href = preg_replace('#^http://#i', 'https://', $href);
					$attributes = preg_replace(
						'/href=["\'][^"\']*["\']/i',
						'href="' . esc_attr($href) . '"',
						$attributes
					);
				}

				// Для ссылок на документы добавляем атрибут download,
				// чтобы браузер всегда запускал скачивание (актуально для docx и др. офисных форматов).
				$path = (string) parse_url($href, PHP_URL_PATH);
				$path = rawurldecode($path);
				$ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
				if ($ext !== '' && in_array($ext, $file_extensions_for_download, true)) {
					if (!preg_match('/\sdownload(\s*=\s*["\'][^"\']*["\'])?/i', $attributes)) {
						$attributes .= ' download';
					}
				}

				// Проверяем, является ли ссылка внешней
				$is_external = false;
				$is_bsistudy = false;
				if (preg_match('/^https?:\/\//i', $href)) {
					$link_url = parse_url($href);
					$link_host = !empty($link_url['host']) ? str_replace('www.', '', $link_url['host']) : '';
					if ($link_host && $link_host !== $site_host) {
						$is_external = true;
						// Проверяем, является ли это bsistudy.ru
						if ($link_host === 'bsistudy.ru') {
							$is_bsistudy = true;
						}
					}
				}

				if ($is_external) {
					// Проверяем, есть ли уже rel атрибут
					if (preg_match('/rel=["\']([^"\']*)["\']/i', $attributes, $rel_matches)) {
						$existing_rel = $rel_matches[1];
						$rel_parts = explode(' ', $existing_rel);

						if (!in_array('noopener', $rel_parts)) {
							$rel_parts[] = 'noopener';
						}
						// Для bsistudy.ru НЕ добавляем noreferrer, чтобы передать referrer
						if (!$is_bsistudy && !in_array('noreferrer', $rel_parts)) {
							$rel_parts[] = 'noreferrer';
						}

						$new_rel = implode(' ', $rel_parts);
						$attributes = preg_replace('/rel=["\'][^"\']*["\']/i', 'rel="' . esc_attr($new_rel) . '"', $attributes);
					} else {
						// Для bsistudy.ru добавляем только noopener, без noreferrer
						if ($is_bsistudy) {
							$attributes .= ' rel="noopener"';
						} else {
							$attributes .= ' rel="noopener noreferrer"';
						}
					}

					return '<a ' . $attributes . '>';
				}

				return '<a ' . $attributes . '>';
			},
			$content
		);
	}
	return $content;
}
add_filter('the_content', 'bsi_add_noreferrer_to_external_links', 99);
add_filter('widget_text', 'bsi_add_noreferrer_to_external_links', 99);

// Обработка прямого доступа к шаблону редиректа для bsistudy.ru
add_action('template_redirect', function () {
	if (isset($_GET['url']) && basename($_SERVER['REQUEST_URI']) === 'redirect-bsistudy.php') {
		load_template(get_template_directory() . '/redirect-bsistudy.php');
		exit;
	}
});

// ВРЕМЕННО: примерка шрифта Onest вместо Inter. Отключается комментированием
// этой строки или параметром ?font=inter. Удалить после решения.
require get_template_directory() . '/inc/dev-font-onest.php';

require get_template_directory() . '/inc/seo.php';
require get_template_directory() . '/inc/schema.php';
require get_template_directory() . '/inc/custom-header.php';

require get_template_directory() . '/inc/template-tags.php';

require get_template_directory() . '/inc/template-functions.php';

require get_template_directory() . '/inc/customizer.php';

if (defined('JETPACK__VERSION')) {
	require get_template_directory() . '/inc/jetpack.php';
}

add_filter('wpseo_breadcrumb_separator', function ($separator) {
	return '<span class="breadcrumb-separator"></span>';
});

function bsi_track_news_views()
{
	if (!is_singular('news')) {
		return;
	}

	$post_id = get_queried_object_id();
	if (!$post_id) {
		return;
	}

	$views = (int) get_post_meta($post_id, 'news_views', true);
	$views++;
	update_post_meta($post_id, 'news_views', $views);
}

add_action('wp', 'bsi_track_news_views');

// Временно: отключить срок показа на фронте + поля/колонки в админке. Удалить блок — включить обратно.
if (!defined('BSI_CONTENT_SCHEDULE_DISABLED')) {
	define('BSI_CONTENT_SCHEDULE_DISABLED', true);
}

require get_template_directory() . '/inc/services/DateFormatter.php';
require get_template_directory() . '/inc/helpers.php';
require get_template_directory() . '/inc/helpers/insurance.php';
require get_template_directory() . '/inc/helpers/content-schedule.php';
// Раньше CPT: файлы записей-разделов страны вызывают регистратор при подключении.
require get_template_directory() . '/inc/helpers/country-section-singular.php';
require get_template_directory() . '/inc/helpers/agency-events.php';
require get_template_directory() . '/inc/helpers/pagination.php';
require get_template_directory() . '/inc/helpers/orphan-country-guard.php';
require get_template_directory() . '/inc/helpers/webp.php';
require get_template_directory() . '/inc/helpers/lazy-images.php';
require get_template_directory() . '/inc/helpers/resort.php';
require get_template_directory() . '/inc/helpers/search-variants.php';
require get_template_directory() . '/inc/helpers/page-toc.php';
require get_template_directory() . '/inc/admin/content-schedule-publish-box.php';
require get_template_directory() . '/inc/admin/content-schedule-block-editor.php';
require get_template_directory() . '/inc/admin/paragraph-indent.php';
require get_template_directory() . '/inc/admin/icon-picker.php';
require get_template_directory() . '/inc/admin/event-admin.php';
require get_template_directory() . '/inc/admin/event-export.php';
require get_template_directory() . '/inc/admin/education-programs.php';
require get_template_directory() . '/inc/lucide-icons.php';
require get_template_directory() . '/inc/cookie-consent.php';
require get_template_directory() . '/inc/duplicate-post.php';
require get_template_directory() . '/inc/admin/auto-slug-on-title-change.php';

/* Временно скрытые разделы сайта (сейчас — круизы). */
require get_template_directory() . '/inc/hidden-sections.php';

/* Группировка админ-меню по хабам. */
require get_template_directory() . '/inc/admin/menu-hubs.php';

/* Параметры визита для Метрики на карточках контента. */
require get_template_directory() . '/inc/ym-content-params.php';
require get_template_directory() . '/inc/admin/webp-convert.php';
/* Страница «Детализация счёта» отключена: источника данных нет.
   Подробности — wiki/raw/samotour.md, раздел «Детализация счёта».
require get_template_directory() . '/inc/admin/invoice-detail.php'; */
require get_template_directory() . '/inc/disable-slug-redirects.php';
require get_template_directory() . '/inc/hotel-page/view.php';
require get_template_directory() . '/inc/hotels-api/functions.php';
require get_template_directory() . '/inc/admin-menu-setup.php';
require get_template_directory() . '/inc/disable-comments.php';
require get_template_directory() . '/inc/admin-tour-prices-cache.php';
require get_template_directory() . '/inc/menus-functions.php';

require get_template_directory() . '/inc/post-types/country.php';
require get_template_directory() . '/inc/post-types/news.php';
require get_template_directory() . '/inc/post-types/custom-post-event.php';
require get_template_directory() . '/inc/post-types/custom-post-partner.php';
require get_template_directory() . '/inc/post-types/documentation.php';
require get_template_directory() . '/inc/post-types/agency-events.php';
require get_template_directory() . '/inc/post-types/custom-post-types-hotel.php';
require get_template_directory() . '/inc/post-types/education.php';
require get_template_directory() . '/inc/post-types/promo.php';
require get_template_directory() . '/inc/post-types/awards.php';
require get_template_directory() . '/inc/post-types/banner.php';
require get_template_directory() . '/inc/post-types/banner-second.php';
require get_template_directory() . '/inc/post-types/banner-third.php';
require get_template_directory() . '/inc/post-types/banner-hotels.php';
require get_template_directory() . '/inc/post-types/visa.php';
require get_template_directory() . '/inc/post-types/best-offers.php';
require get_template_directory() . '/inc/post-types/tour.php';
require get_template_directory() . '/inc/post-types/tourist-memo.php';
require get_template_directory() . '/inc/post-types/entry-rules.php';
require get_template_directory() . '/inc/post-types/hotel-info.php';
require get_template_directory() . '/inc/post-types/hotel-deposits.php';
require get_template_directory() . '/inc/post-types/project.php';
require get_template_directory() . '/inc/post-types/insurance.php';
require get_template_directory() . '/inc/post-types/vacancy.php';
require get_template_directory() . '/inc/helpers/vacancy.php';
require get_template_directory() . '/inc/helpers/country-cases.php';
require get_template_directory() . '/inc/helpers/country-transfers.php';
require get_template_directory() . '/inc/helpers/event-price.php';
require get_template_directory() . '/inc/helpers/event-offers.php';
require get_template_directory() . '/inc/helpers/event-page.php';
require get_template_directory() . '/inc/helpers/event-legacy-migrate.php';
require get_template_directory() . '/inc/helpers/crosstour.php';
require get_template_directory() . '/inc/post-types/excursion.php';
require get_template_directory() . '/inc/post-types/sight.php';
require get_template_directory() . '/inc/requests/event-tours-filter.php';
require get_template_directory() . '/inc/requests/agency-event-registration.php';
require get_template_directory() . '/inc/requests/batch-prices.php';

require_once get_template_directory() . '/inc/samo/ca-cert.php';
require_once get_template_directory() . '/inc/samo/config.php';
require_once get_template_directory() . '/inc/samo/SamoClient.php';
require_once get_template_directory() . '/inc/samo/SamoEndpoints.php';
require_once get_template_directory() . '/inc/samo/SamoService.php';
require_once get_template_directory() . '/inc/samo/ajax/routes.php';

require get_template_directory() . '/custom-fields/hotel-fields.php';
require get_template_directory() . '/custom-fields/country-hotels-api.php';
require get_template_directory() . '/custom-fields/country-transfers.php';
require get_template_directory() . '/custom-fields/resort-hotels-api.php';
require get_template_directory() . '/custom-fields/news.php';
require get_template_directory() . '/custom-fields/promo.php';
require get_template_directory() . '/custom-fields/content-schedule.php';
require get_template_directory() . '/custom-fields/page-toc.php';
require get_template_directory() . '/custom-fields/pages/contacts.php';
require get_template_directory() . '/custom-fields/pages/bonus.php';
require get_template_directory() . '/custom-fields/award.php';
require get_template_directory() . '/custom-fields/partner.php';
require get_template_directory() . '/custom-fields/banner.php';
require get_template_directory() . '/custom-fields/banner-second.php';
require get_template_directory() . '/custom-fields/banner-third.php';
require get_template_directory() . '/custom-fields/banner-hotels.php';
require get_template_directory() . '/custom-fields/visa.php';
require get_template_directory() . '/custom-fields/visa-type.php';
require get_template_directory() . '/custom-fields/best-offers.php';
require get_template_directory() . '/custom-fields/resort.php';
require get_template_directory() . '/custom-fields/pages/mice.php';
require get_template_directory() . '/custom-fields/pages/bsimice.php';
require get_template_directory() . '/custom-fields/pages/delovoy.php';
require get_template_directory() . '/custom-fields/mice-settings.php';
require get_template_directory() . '/inc/mice-reviews-slider-defaults.php';
require get_template_directory() . '/inc/mice-parent-page-reviews.php';
require get_template_directory() . '/custom-fields/pages/visa.php';
require get_template_directory() . '/custom-fields/pages/main-banners.php';
require get_template_directory() . '/custom-fields/pages/gde-kupit.php';
require get_template_directory() . '/custom-fields/insurance.php';
require get_template_directory() . '/custom-fields/education-fields.php';
require get_template_directory() . '/custom-fields/pages/front-page.php';
require get_template_directory() . '/custom-fields/pages/education.php';
require get_template_directory() . '/custom-fields/pages/event-tours.php';
require get_template_directory() . '/custom-fields/currency-settings.php';
require get_template_directory() . '/custom-fields/maintenance-modal.php';
require get_template_directory() . '/custom-fields/vacancy.php';
require get_template_directory() . '/inc/requests/ajax-vacancy-apply.php';
require get_template_directory() . '/inc/requests/ajax-check-claim.php';

require get_template_directory() . '/inc/requests/ajax-fit.php';
require get_template_directory() . '/inc/requests/ajax-visa-form.php';
require get_template_directory() . '/inc/requests/ajax-single-visa-form.php';
require get_template_directory() . '/inc/bsimice-lead-recipients.php';
require get_template_directory() . '/inc/mail-lead-helpers.php';
require get_template_directory() . '/inc/requests/ajax-bsimice-form.php';
require get_template_directory() . '/inc/bsimice-menu-anchors.php';
require get_template_directory() . '/inc/requests/ajax-insurance-form.php';
require get_template_directory() . '/inc/requests/samo.php';
require get_template_directory() . '/inc/requests/ajax-cbr-rates.php';
require get_template_directory() . '/inc/requests/news.php';
require get_template_directory() . '/inc/requests/promo-filter.php';
require get_template_directory() . '/inc/requests/resort-hotels.php';
require get_template_directory() . '/inc/requests/country-tours.php';
require get_template_directory() . '/inc/requests/tours-filter.php';
require get_template_directory() . '/inc/requests/excursions-filter.php';
require get_template_directory() . '/inc/requests/ajax-excursion-booking.php';
require get_template_directory() . '/inc/requests/ajax-sight-request.php';
require get_template_directory() . '/inc/requests/ajax-resort-request.php';
require get_template_directory() . '/inc/requests/ajax-tour-booking.php';
require get_template_directory() . '/inc/requests/ajax-hotel-request.php';
require get_template_directory() . '/inc/requests/ajax-hotels-api-catalog.php';
require get_template_directory() . '/inc/requests/ajax-hotels-api-quote.php';
require get_template_directory() . '/inc/requests/ajax-hotels-api-prices.php';
require get_template_directory() . '/inc/requests/ajax-hotels-api-search.php';
require get_template_directory() . '/inc/requests/ajax-hotels-api-tripadvisor.php';

// Убедиться что page-tours.php загружается для страницы туров
add_filter('template_include', function ($template) {
	if (is_page()) {
		$page = get_queried_object();
		if ($page && $page->post_name === 'tury') {
			$tours_template = get_template_directory() . '/page-tours.php';
			if (file_exists($tours_template)) {
				return $tours_template;
			}
		}
	}
	return $template;
}, 99);

require get_template_directory() . '/inc/requests/popular-hotels-section.php';
require get_template_directory() . '/inc/requests/popular-tours-section.php';
require get_template_directory() . '/inc/requests/popular-education-section.php';
require get_template_directory() . '/inc/requests/projects.php';
require get_template_directory() . '/inc/requests/education-filter.php';
require get_template_directory() . '/inc/services/class-bsi-mailer.php';
require get_template_directory() . '/inc/services/leads.php';
if (is_admin()) {
	require get_template_directory() . '/inc/admin/leads-page.php';
	require get_template_directory() . '/inc/admin/leads-export.php';
}
require get_template_directory() . '/inc/services/currency-history.php';
add_action('phpmailer_init', ['BSI_Mailer', 'configure_smtp']);
require get_template_directory() . '/inc/recaptcha.php';
require get_template_directory() . '/inc/requests/ajax-education-program-form.php';
require get_template_directory() . '/inc/requests/ajax-event-ticket-form.php';
require get_template_directory() . '/inc/requests/ajax-cbr-rates-history.php';

// Обработка параметров фильтров для страницы туров
add_action('template_redirect', function () {
	global $wp_query;

	$has_tours_params = !empty($_GET['country']) || !empty($_GET['region']) ||
		!empty($_GET['resort']) || !empty($_GET['tour_type']) ||
		!empty($_GET['search']) || !empty($_GET['price_min']) ||
		!empty($_GET['price_max']) || !empty($_GET['date_from']) ||
		!empty($_GET['date_to']) || !empty($_GET['sort']) ||
		!empty($_GET['view']) || !empty($_GET['per_page']) || !empty($_GET['page']);

	if (!$has_tours_params) {
		return;
	}

	$tours_page = get_page_by_path('tury');
	if (!$tours_page) {
		$tours_page_ids = get_posts([
			'post_type' => 'page',
			'post_status' => 'publish',
			'meta_query' => [
				[
					'key' => '_wp_page_template',
					'value' => 'page-tours.php',
					'compare' => '=',
				],
			],
			'posts_per_page' => 1,
			'fields' => 'ids',
		]);

		if (!empty($tours_page_ids)) {
			$tours_page = get_post((int) $tours_page_ids[0]);
		}
	}

	if (!$tours_page instanceof WP_Post) {
		return;
	}

	$request_uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
	$path_info = (string) parse_url($request_uri, PHP_URL_PATH);
	$tours_slug = (string) $tours_page->post_name;
	$path_matches = $path_info !== '' && preg_match('#/' . preg_quote($tours_slug, '#') . '/?$#', $path_info);

	// Guard применяется только на URL страницы туров.
	if (!$path_matches) {
		return;
	}

	// Если это 404 или путь не совпадает, но есть параметры туров - подставляем страницу туров.
	if ($wp_query->is_404) {
		$wp_query->queried_object = $tours_page;
		$wp_query->queried_object_id = (int) $tours_page->ID;
		$wp_query->post = $tours_page;
		$wp_query->posts = [$tours_page];
		$wp_query->post_count = 1;
		$wp_query->is_404 = false;
		$wp_query->is_page = true;
		$wp_query->is_singular = true;

		global $post;
		$post = $tours_page;
		setup_postdata($post);

		$template = locate_template('page-tours.php');
		if ($template) {
			status_header(200);
			include $template;
			exit;
		}
	}

	if (is_page() && get_page_template_slug() === 'page-tours.php' && $wp_query->is_404) {
		$wp_query->is_404 = false;
		status_header(200);
	}
}, 0);

// Обработка параметров фильтров для страницы образования
add_action('template_redirect', function () {
	global $wp_query;

	// Проверяем по REQUEST_URI, находимся ли мы на странице туров
	$request_uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';

	// Извлекаем путь без query string для проверки
	$path_info = parse_url($request_uri, PHP_URL_PATH);

	// Если это страница туров - пропускаем фильтр образования
	if (preg_match('#/tury/?(?:\?|$)#', $path_info)) {
		return;
	}

	// Проверяем, есть ли параметры фильтров образования
	$has_education_params = !empty($_GET['program']) || !empty($_GET['language']) ||
		!empty($_GET['type']) || !empty($_GET['accommodation']) ||
		!empty($_GET['country']) || !empty($_GET['age']) ||
		!empty($_GET['age_min']) || !empty($_GET['age_max']) ||
		!empty($_GET['duration']) || !empty($_GET['duration_min']) ||
		!empty($_GET['duration_max']) || !empty($_GET['date_from']) ||
		!empty($_GET['date_to']) || !empty($_GET['sort']);

	if (!$has_education_params) {
		return;
	}

	// Ищем страницу с шаблоном образования
	$education_page = get_posts([
		'post_type' => 'page',
		'post_status' => 'publish',
		'meta_query' => [
			[
				'key' => '_wp_page_template',
				'value' => 'page-education.php',
				'compare' => '=',
			],
		],
		'posts_per_page' => 1,
		'fields' => 'ids',
	]);

	if (empty($education_page)) {
		return;
	}

	$education_page_id = $education_page[0];
	$education_page_obj = get_post($education_page_id);
	$education_page_slug = $education_page_obj->post_name;

	// Проверяем, соответствует ли путь slug страницы образования
	$path_matches = false;
	if (!empty($path_info)) {
		// Проверяем точное совпадение или что путь содержит slug
		if (preg_match('#/' . preg_quote($education_page_slug) . '/?(?:\?|$)#', $path_info)) {
			$path_matches = true;
		}
	}

	// Guard применяется только на URL страницы образования: иначе любой чужой
	// адрес с ?country=/?sort=/?type= отдавал каталог образования (дубли в индексе).
	if (!$path_matches) {
		return;
	}

	// На своём пути параметры фильтров не должны приводить к 404 — подставляем страницу.
	if ($wp_query->is_404) {
		// Устанавливаем правильный post объект
		$wp_query->queried_object = $education_page_obj;
		$wp_query->queried_object_id = $education_page_id;
		$wp_query->post = $education_page_obj;
		$wp_query->posts = [$education_page_obj];
		$wp_query->post_count = 1;
		$wp_query->is_404 = false;
		$wp_query->is_page = true;
		$wp_query->is_singular = true;

		// Устанавливаем глобальную переменную $post
		global $post;
		$post = $education_page_obj;
		setup_postdata($post);

		// Загружаем шаблон
		$template = locate_template('page-education.php');
		if ($template) {
			status_header(200);
			include $template;
			exit;
		}
	}

	// Если это уже правильная страница, просто убеждаемся что не 404
	if (is_page() && get_page_template_slug() === 'page-education.php') {
		if ($wp_query->is_404) {
			$wp_query->is_404 = false;
			status_header(200);
		}
	}
}, 1);




add_action('acf/init', function () {
	acf_update_setting('show_updates', false);
});




add_action('admin_init', function () {
	if (!current_user_can('manage_options'))
		return;
	if (empty($_GET['sync_country_regions']))
		return;

	$country_ids = get_posts([
		'post_type' => 'country',
		'post_status' => 'publish',
		'posts_per_page' => -1,
		'post_parent' => 0,
		'fields' => 'ids',
	]);

	foreach ($country_ids as $country_id) {
		$post = get_post($country_id);
		if (!$post)
			continue;

		$slug = $post->post_name;
		$title = $post->post_title;

		$existing = term_exists($slug, 'region');

		if (!$existing) {
			$created = wp_insert_term($title, 'region', ['slug' => $slug, 'parent' => 0]);
			if (!is_wp_error($created) && !empty($created['term_id'])) {
				update_term_meta((int) $created['term_id'], 'country_post_id', (int) $country_id);
				update_post_meta((int) $country_id, 'region_country_term_id', (int) $created['term_id']);
			}
			continue;
		}

		$term_id = is_array($existing) ? (int) $existing['term_id'] : (int) $existing;
		wp_update_term($term_id, 'region', ['name' => $title, 'slug' => $slug, 'parent' => 0]);
		update_term_meta($term_id, 'country_post_id', (int) $country_id);
		update_post_meta((int) $country_id, 'region_country_term_id', (int) $term_id);
	}

	wp_die('OK');
});







/**
 * Верификация Яндекс.Вебмастера: отдаём yandex_fbd4274536150bcf.html из корня сайта.
 * Файл нельзя положить в корень через деплой (деплоится только папка темы),
 * поэтому контент отдаётся хуком по корневому URL.
 */
add_action('init', function () {
	$path = (string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);

	if (trim($path, '/') !== 'yandex_fbd4274536150bcf.html') {
		return;
	}

	header('Content-Type: text/html; charset=UTF-8');
	echo "<html>\n    <head>\n        <meta http-equiv=\"Content-Type\" content=\"text/html; charset=UTF-8\">\n    </head>\n    <body>Verification: fbd4274536150bcf</body>\n</html>";
	exit;
});
