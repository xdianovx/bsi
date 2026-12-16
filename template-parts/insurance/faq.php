<?php
/**
 * Блок «Частые вопросы» — общий для всего раздела «Страхование».
 *
 * Данные лежат на странице с шаблоном page-insurance.php (ACF-поле insurance_faq)
 * и выводятся как в каталоге, так и на страницах страховых продуктов.
 *
 * @package bsi
 */

declare(strict_types=1);

if (!function_exists('bsi_insurance_faq_answer_html')) {
	/**
	 * Текст ответа из textarea → абзацы и списки.
	 *
	 * Строка с «- » или «— » в начале — пункт списка. После абзаца,
	 * который кончается двоеточием, все следующие строки тоже пункты.
	 * Остальные строки — абзацы.
	 */
	function bsi_insurance_faq_answer_html(string $text): string
	{
		$lines = preg_split('/\R/u', $text) ?: [];
		$html = '';
		$list = [];
		$list_mode = false;

		$flush = static function () use (&$list, &$html): void {
			if ($list) {
				$html .= '<ul><li>' . implode('</li><li>', $list) . '</li></ul>';
				$list = [];
			}
		};

		foreach ($lines as $line) {
			$line = trim($line);

			if ($line === '') {
				continue;
			}

			$is_dash = (bool) preg_match('/^[-—–•]\s*/u', $line);
			$clean = wp_kses_post(trim((string) preg_replace('/^[-—–•]\s*/u', '', $line)));

			if ($is_dash || ($list_mode && !str_ends_with($line, ':'))) {
				$list[] = $clean;
				continue;
			}

			$flush();
			$html .= '<p>' . $clean . '</p>';
			$list_mode = str_ends_with($line, ':');
		}

		$flush();

		return $html;
	}
}

$faq_page_id = function_exists('bsi_insurance_page_id') ? bsi_insurance_page_id() : 0;

if (!$faq_page_id || !function_exists('have_rows') || !have_rows('insurance_faq', $faq_page_id)) {
	return;
}

$faq_items = [];

while (have_rows('insurance_faq', $faq_page_id)):
	the_row();
	$question = (string) get_sub_field('question');
	// Сырой текст без <br> от ACF: разметку абзацев и списков собираем сами.
	$answer = bsi_insurance_faq_answer_html((string) get_sub_field('answer', false));

	if ($question && $answer) {
		$faq_items[] = ['question' => $question, 'answer' => $answer];
	}
endwhile;

if (empty($faq_items)) {
	return;
}

get_template_part('template-parts/faq/faq', null, [
	'id' => 'insurance-faq',
	'title' => 'Частые вопросы',
	'items' => $faq_items,
	// Каталог раздела пока на белом фоне, продукт — на сером
	'on_white' => is_page_template('page-insurance.php'),
]);
