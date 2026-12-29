<?php
/**
 * Программы школы в админке: в свёрнутой строке название, длительность и цена.
 *
 * Какие поля видны — класс `-collapsed-target` в custom-fields/education-fields.php.
 *
 * @package bsi
 */

declare(strict_types=1);

add_action('admin_enqueue_scripts', function (string $hook): void {
	if (!in_array($hook, ['post.php', 'post-new.php'], true)) {
		return;
	}

	$screen = function_exists('get_current_screen') ? get_current_screen() : null;

	if (!$screen || $screen->post_type !== 'education') {
		return;
	}

	$path = get_template_directory() . '/js/admin/education-programs.js';

	wp_enqueue_script(
		'bsi-education-programs',
		get_template_directory_uri() . '/js/admin/education-programs.js',
		['jquery', 'acf-input'],
		file_exists($path) ? (string) filemtime($path) : null,
		true
	);

	wp_add_inline_style('acf-input', bsi_education_programs_admin_css());
});

function bsi_education_programs_admin_css(): string
{
	return <<<'CSS'
.bsi-programs-toggle {
	display: flex;
	gap: 8px;
	margin-bottom: 12px;
}

.acf-field-education-programs .acf-row.-collapsed > .acf-fields {
	display: flex;
	align-items: flex-end;
}

.acf-field-education-programs .acf-row.-collapsed > .acf-fields > .acf-field.-collapsed-target {
	flex: 0 0 130px;
	order: 2;
	box-sizing: border-box;
	width: auto !important;
	min-height: 0 !important;
	padding: 8px;
	border: 0;
}

.acf-field-education-programs .acf-row.-collapsed > .acf-fields > .acf-field-program-title.-collapsed-target {
	flex: 1 1 0;
	order: 0;
	min-width: 0;
}

.acf-field-education-programs .acf-row.-collapsed > .acf-fields > .acf-field-program-duration.-collapsed-target {
	order: 1;
}

.acf-field-education-programs .acf-row.-collapsed > .acf-fields > .acf-field-program-price-per-week-currency.-collapsed-target {
	flex-basis: 90px;
	order: 3;
}

.acf-field-education-programs .acf-row.-collapsed > .acf-fields > .acf-field .description {
	display: none;
}

.acf-field-education-programs .acf-row.-collapsed > .acf-fields > .acf-field .acf-label label {
	overflow: hidden;
	margin: 0 0 4px;
	text-overflow: ellipsis;
	white-space: nowrap;
}

/* Подписи — только в первой строке, как шапка таблицы. */
@media (min-width: 783px) {
	.acf-field-education-programs .acf-row.-collapsed:not(:first-child) > .acf-fields > .acf-field > .acf-label {
		display: none;
	}
}

@media (max-width: 782px) {
	.acf-field-education-programs .acf-row.-collapsed > .acf-fields {
		flex-wrap: wrap;
	}

	.acf-field-education-programs .acf-row.-collapsed > .acf-fields > .acf-field-program-title.-collapsed-target {
		flex-basis: 100%;
	}

	.acf-field-education-programs .acf-row.-collapsed > .acf-fields > .acf-field.-collapsed-target:not(.acf-field-program-title) {
		flex: 1 1 0;
		min-width: 0;
	}
}
CSS;
}
