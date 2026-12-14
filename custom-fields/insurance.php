<?php
/**
 * ACF-поля для CPT «Страхование».
 *
 * Каждая запись — мини-лендинг страхового продукта:
 * ключевые параметры → преимущества → покрытие → как оформить →
 * цены (открытые карточки) → документы → вопросы.
 *
 * @package bsi
 */

declare(strict_types=1);

add_action('acf/init', function () {
	if (!function_exists('acf_add_local_field_group')) {
		return;
	}

	require_once get_template_directory() . '/template-parts/ui/icon.php';

	$icon_choices = [];
	if (function_exists('bsi_ui_icons')) {
		foreach (bsi_ui_icons() as $slug => $label) {
			$icon_choices[$slug] = $label;
		}
	}

	/**
	 * Поле выбора иконки: radio с превью SVG (см. inc/admin/icon-picker.php).
	 */
	$icon_field = static function (string $key, string $instructions = ''): array {
		return [
			'key' => $key,
			'label' => 'Иконка',
			'name' => 'icon',
			'type' => 'radio',
			'allow_null' => 1,
			'other_choice' => 0,
			'layout' => 'vertical',
			'instructions' => $instructions,
			'choices' => [],
			'wrapper' => ['class' => 'bsi-icon-picker'],
		];
	};

	$fill_icons = static function (array $field) use ($icon_choices): array {
		$field['choices'] = $icon_choices;
		return $field;
	};

	acf_add_local_field_group([
		'key' => 'group_insurance_fields',
		'title' => 'Страховой продукт',
		'menu_order' => 0,
		'position' => 'normal',
		'style' => 'default',
		'location' => [
			[
				[
					'param' => 'post_type',
					'operator' => '==',
					'value' => 'insurance',
				],
			],
		],
		'fields' => [

			// ─── Ключевые параметры ───────────────────────────────────────
			[
				'key' => 'field_insurance_tab_info',
				'label' => 'Ключевые параметры',
				'type' => 'tab',
				'placement' => 'top',
			],
			[
				'key' => 'field_insurance_info',
				'label' => 'Ключевые параметры',
				'name' => 'insurance_info',
				'type' => 'repeater',
				'instructions' => 'Плитки в шапке: страховая сумма, цена «от», франшиза, возраст. Оптимально 3–4 штуки.',
				'layout' => 'block',
				'button_label' => 'Добавить параметр',
				'sub_fields' => [
					$fill_icons($icon_field('field_insurance_info_icon')),
					[
						'key' => 'field_insurance_info_key',
						'label' => 'Название',
						'name' => 'key',
						'type' => 'text',
						'placeholder' => 'Страховая сумма',
						'wrapper' => ['width' => '50'],
					],
					[
						'key' => 'field_insurance_info_value',
						'label' => 'Значение',
						'name' => 'value',
						'type' => 'text',
						'placeholder' => '40 000 у.е.',
						'wrapper' => ['width' => '50'],
					],
				],
			],
			[
				'key' => 'field_insurance_hero_note',
				'label' => 'Примечание под параметрами',
				'name' => 'insurance_hero_note',
				'type' => 'text',
				'instructions' => 'Например: «Оплата в рублях по курсу ЦБ РФ на день оформления полиса».',
			],
			[
				'key' => 'field_insurance_hero_bg',
				'label' => 'Фон шапки',
				'name' => 'insurance_hero_bg',
				'type' => 'image',
				'return_format' => 'id',
				'preview_size' => 'medium',
				'library' => 'all',
				'instructions' => 'Широкая картинка 1920×820, светлая, сюжет справа — слева идёт текст. Без фона шапка выводится по центру с круглой миниатюрой.',
			],

			// ─── Риски ────────────────────────────────────────────────────
			[
				'key' => 'field_insurance_tab_benefits',
				'label' => 'Риски',
				'type' => 'tab',
				'placement' => 'top',
			],
			[
				'key' => 'field_insurance_benefits',
				'label' => 'Риски, входящие в полис',
				'name' => 'insurance_benefits',
				'type' => 'repeater',
				'instructions' => 'Карточки с иконками. Оптимально 3–6 штук.',
				'layout' => 'block',
				'button_label' => 'Добавить риск',
				'sub_fields' => [
					$fill_icons($icon_field('field_insurance_benefit_icon')),
					[
						'key' => 'field_insurance_benefit_title',
						'label' => 'Заголовок',
						'name' => 'title',
						'type' => 'text',
					],
					[
						'key' => 'field_insurance_benefit_desc',
						'label' => 'Описание',
						'name' => 'description',
						'type' => 'textarea',
						'rows' => 3,
						'new_lines' => '',
					],
				],
			],

			// ─── Покрытие ─────────────────────────────────────────────────
			[
				'key' => 'field_insurance_tab_coverage',
				'label' => 'Условия',
				'type' => 'tab',
				'placement' => 'top',
			],
			[
				'key' => 'field_insurance_coverage',
				'label' => 'Подробнее об условиях',
				'name' => 'insurance_coverage',
				'type' => 'repeater',
				'layout' => 'block',
				'button_label' => 'Добавить пункт',
				'sub_fields' => [
					[
						'key' => 'field_insurance_coverage_title',
						'label' => 'Пункт',
						'name' => 'title',
						'type' => 'wysiwyg',
						'tabs' => 'all',
						'toolbar' => 'basic',
						'media_upload' => 0,
						'wrapper' => ['width' => '70'],
					],
					[
						'key' => 'field_insurance_coverage_limit',
						'label' => 'Лимит или условие',
						'name' => 'limit',
						'type' => 'text',
						'instructions' => 'Короткая приписка справа от пункта: «до 150 у.е.», «только «Все включено»». Необязательно.',
						'wrapper' => ['width' => '30'],
					],
				],
			],
			[
				'key' => 'field_insurance_exclusions',
				'label' => 'Что не покрывает',
				'name' => 'insurance_exclusions',
				'type' => 'repeater',
				'instructions' => 'Короткая выжимка. Полный перечень исключений — в блоке «Цены».',
				'layout' => 'table',
				'button_label' => 'Добавить пункт',
				'sub_fields' => [
					[
						'key' => 'field_insurance_exclusion_title',
						'label' => 'Пункт',
						'name' => 'title',
						'type' => 'text',
					],
				],
			],

			// ─── Условия и правила ────────────────────────────────────────
			[
				'key' => 'field_insurance_tab_rules',
				'label' => 'Цены',
				'type' => 'tab',
				'placement' => 'top',
			],
			[
				'key' => 'field_insurance_rules',
				'label' => 'Блоки правил',
				'name' => 'insurance_rules',
				'type' => 'repeater',
				'instructions' => 'Выводятся открытыми карточками в разделе «Страховая сумма и цена страховки». Сюда — выдержки из Правил страхования: страховой случай, исключения, действия при страховом случае, документы для выплаты.',
				'layout' => 'block',
				'button_label' => 'Добавить блок',
				'sub_fields' => [
					[
						'key' => 'field_insurance_rule_title',
						'label' => 'Заголовок блока',
						'name' => 'title',
						'type' => 'text',
						'placeholder' => 'Что не является страховым случаем',
					],
					[
						'key' => 'field_insurance_rule_content',
						'label' => 'Текст',
						'name' => 'content',
						'type' => 'wysiwyg',
						'tabs' => 'all',
						'media_upload' => 0,
					],
				],
			],
			[
				'key' => 'field_insurance_content_title',
				'label' => 'Заголовок для текста из редактора',
				'name' => 'insurance_content_title',
				'type' => 'text',
				'instructions' => 'Содержимое редактора выводится последней карточкой раздела «Цены». По умолчанию — «Полный текст правил страхования».',
				'wrapper' => ['width' => '50'],
			],
			[
				'key' => 'field_insurance_rules_url',
				'label' => 'Ссылка на полные правила',
				'name' => 'insurance_rules_url',
				'type' => 'url',
				'wrapper' => ['width' => '50'],
			],

			// ─── Документы ────────────────────────────────────────────────
			[
				'key' => 'field_insurance_tab_docs',
				'label' => 'Документы',
				'type' => 'tab',
				'placement' => 'top',
			],
			[
				'key' => 'field_insurance_docs',
				'label' => 'Документы для скачивания',
				'name' => 'insurance_docs',
				'type' => 'repeater',
				'layout' => 'table',
				'button_label' => 'Добавить документ',
				'sub_fields' => [
					[
						'key' => 'field_insurance_doc_title',
						'label' => 'Название',
						'name' => 'title',
						'type' => 'text',
					],
					[
						'key' => 'field_insurance_doc_file',
						'label' => 'Файл',
						'name' => 'file',
						'type' => 'file',
						'return_format' => 'array',
						'wrapper' => ['width' => '40'],
					],
				],
			],

		],
	]);

	/**
	 * Общий блок «Как оформить» — один на весь раздел.
	 * Живёт на странице с шаблоном «Страхование», выводится и в каталоге,
	 * и на страницах продуктов.
	 */
	acf_add_local_field_group([
		'key' => 'group_insurance_page_fields',
		'title' => 'Раздел «Страхование» — общие блоки',
		'menu_order' => 0,
		'position' => 'normal',
		'style' => 'default',
		'location' => [
			[
				[
					'param' => 'page_template',
					'operator' => '==',
					'value' => 'page-insurance.php',
				],
			],
		],
		'fields' => [
			[
				'key' => 'field_insurance_steps_title',
				'label' => 'Заголовок блока',
				'name' => 'insurance_steps_title',
				'type' => 'text',
				'placeholder' => 'Как оформить',
				'instructions' => 'По умолчанию — «Как оформить».',
			],
			[
				'key' => 'field_insurance_steps',
				'label' => 'Шаги оформления',
				'name' => 'insurance_steps',
				'type' => 'repeater',
				'instructions' => 'Общие для всего раздела: выводятся и в каталоге, и на страницах страховых продуктов.',
				'layout' => 'block',
				'button_label' => 'Добавить шаг',
				'sub_fields' => [
					[
						'key' => 'field_insurance_step_order',
						'label' => 'Номер шага',
						'name' => 'order',
						'type' => 'number',
						'wrapper' => ['width' => '20'],
					],
					[
						'key' => 'field_insurance_step_title',
						'label' => 'Заголовок',
						'name' => 'title',
						'type' => 'text',
						'wrapper' => ['width' => '80'],
					],
					[
						'key' => 'field_insurance_step_desc',
						'label' => 'Описание',
						'name' => 'description',
						'type' => 'textarea',
						'rows' => 3,
						'new_lines' => 'br',
					],
				],
			],
			[
				'key' => 'field_insurance_faq',
				'label' => 'Частые вопросы',
				'name' => 'insurance_faq',
				'type' => 'repeater',
				'instructions' => 'Общие для всего раздела: выводятся и в каталоге, и на страницах страховых продуктов.',
				'layout' => 'block',
				'button_label' => 'Добавить вопрос',
				'sub_fields' => [
					[
						'key' => 'field_insurance_faq_question',
						'label' => 'Вопрос',
						'name' => 'question',
						'type' => 'text',
					],
					[
						'key' => 'field_insurance_faq_answer',
						'label' => 'Ответ',
						'name' => 'answer',
						'type' => 'textarea',
						'rows' => 4,
						'new_lines' => 'br',
					],
				],
			],

			// ── Что делать при страховом случае ──────────────────────────
			[
				'key' => 'field_insurance_tab_claim',
				'label' => 'Страховой случай',
				'type' => 'tab',
				'placement' => 'top',
			],
			[
				'key' => 'field_insurance_claim_title',
				'label' => 'Заголовок блока',
				'name' => 'insurance_claim_title',
				'type' => 'text',
				'placeholder' => 'Что делать при страховом случае',
				'instructions' => 'По умолчанию — «Что делать при страховом случае».',
			],
			[
				'key' => 'field_insurance_claim_intro',
				'label' => 'Вводный текст',
				'name' => 'insurance_claim_intro',
				'type' => 'textarea',
				'rows' => 3,
				'new_lines' => 'br',
			],
			[
				'key' => 'field_insurance_claim_steps',
				'label' => 'Шаги',
				'name' => 'insurance_claim_steps',
				'type' => 'repeater',
				'layout' => 'block',
				'button_label' => 'Добавить шаг',
				'sub_fields' => [
					$fill_icons($icon_field('field_insurance_claim_step_icon')),
					[
						'key' => 'field_insurance_claim_step_title',
						'label' => 'Заголовок',
						'name' => 'title',
						'type' => 'text',
					],
					[
						'key' => 'field_insurance_claim_step_desc',
						'label' => 'Описание',
						'name' => 'description',
						'type' => 'textarea',
						'rows' => 3,
						'new_lines' => 'br',
					],
				],
			],
			[
				'key' => 'field_insurance_claim_phone',
				'label' => 'Телефон сервисного центра',
				'name' => 'insurance_claim_phone',
				'type' => 'text',
				'instructions' => 'Показывается в блоке контакта сервисного центра. Пусто — блок не выводится.',
			],
			[
				'key' => 'field_insurance_claim_phone_note',
				'label' => 'Подпись к телефону',
				'name' => 'insurance_claim_phone_note',
				'type' => 'text',
				'placeholder' => 'Круглосуточно, звонок из-за границы',
			],

			// ── Почему через BSI ─────────────────────────────────────────
			[
				'key' => 'field_insurance_tab_why',
				'label' => 'Почему через нас',
				'type' => 'tab',
				'placement' => 'top',
			],
			[
				'key' => 'field_insurance_why_title',
				'label' => 'Заголовок блока',
				'name' => 'insurance_why_title',
				'type' => 'text',
				'placeholder' => 'Почему через BSI Group',
				'instructions' => 'По умолчанию — «Почему через BSI Group».',
			],
			[
				'key' => 'field_insurance_why_items',
				'label' => 'Пункты',
				'name' => 'insurance_why_items',
				'type' => 'repeater',
				'layout' => 'block',
				'button_label' => 'Добавить пункт',
				'sub_fields' => [
					$fill_icons($icon_field('field_insurance_why_icon')),
					[
						'key' => 'field_insurance_why_item_value',
						'label' => 'Цифра или короткое значение',
						'name' => 'value',
						'type' => 'text',
						'instructions' => 'Например «83 филиала». Можно оставить пустым.',
					],
					[
						'key' => 'field_insurance_why_item_title',
						'label' => 'Заголовок',
						'name' => 'title',
						'type' => 'text',
					],
					[
						'key' => 'field_insurance_why_item_desc',
						'label' => 'Описание',
						'name' => 'description',
						'type' => 'textarea',
						'rows' => 3,
						'new_lines' => 'br',
					],
				],
			],
		],
	]);
});
