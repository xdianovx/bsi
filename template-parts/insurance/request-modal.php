<?php
/**
 * Модалка заявки на странице страхового продукта. Одна на два сценария:
 * [data-insurance-request="consult"] — «Получить консультацию» в шапке,
 * [data-insurance-request="calc"] — «Запросить расчёт» (сейчас кнопки на странице нет, сценарий оставлен).
 * JS подставляет заголовок и request_kind; отправка — тот же обработчик
 * insurance_form, что у формы консультации внизу (js/modules/forms/insurance-form.js).
 *
 * get_template_part('template-parts/insurance/request-modal', null, [
 *   'insurance_title' => 'Страхование багажа',
 * ]);
 *
 * @package bsi
 */

declare(strict_types=1);

$insurance_title = isset($args['insurance_title']) ? (string) $args['insurance_title'] : '';
?>

<div class="modal micromodal-slide" id="modal-insurance-request" aria-hidden="true">
	<div class="modal__overlay" tabindex="-1" data-micromodal-close>
		<div class="modal__container modal-program-booking" role="dialog" aria-modal="true"
			aria-labelledby="modal-insurance-request-title">
			<button class="modal__close modal-program-booking__close" aria-label="Закрыть" data-micromodal-close>
				<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
					<path d="M18 6L6 18M6 6L18 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"
						stroke-linejoin="round" />
				</svg>
			</button>

			<div class="modal__content insurance-calc">
				<h2 class="modal-program-booking__title js-insurance-request-title" id="modal-insurance-request-title">Получить консультацию</h2>
				<?php if ($insurance_title): ?>
					<p class="modal-program-booking__subtitle"><?php echo esc_html($insurance_title); ?></p>
				<?php endif; ?>

				<form class="insurance-calc__form js-insurance-form" novalidate>
					<input type="hidden" name="request_kind" value="consult" class="js-insurance-request-kind">
					<input type="hidden" name="insurance_type" value="<?php echo esc_attr($insurance_title); ?>">

					<div class="insurance-calc__row">
						<div class="input-item input-item--stacked">
							<label for="insurance_calc_name">Имя *</label>
							<input type="text" name="name" id="insurance_calc_name" autocomplete="name" placeholder="Ваше имя">
						</div>

						<div class="input-item input-item--stacked">
							<label for="insurance_calc_phone">Телефон *</label>
							<input type="tel" name="tel" id="insurance_calc_phone" autocomplete="tel" placeholder="+7 (___) ___-__-__">
						</div>
					</div>

					<div class="input-item input-item--stacked">
						<label for="insurance_calc_date">Дата поездки</label>
						<input type="text" name="date" id="insurance_calc_date" placeholder="Когда едете">
					</div>

					<?php
					if (function_exists('bsi_render_privacy_consent_checkbox')) {
						bsi_render_privacy_consent_checkbox([
							'variant' => 'input-item',
							'checkbox_id' => 'insurance-calc-privacy',
							'wrapper_class' => '',
							'html_required' => true,
						]);
					}
					?>

					<button type="submit" class="btn btn-accent insurance-calc__submit">Отправить заявку</button>

					<div class="js-insurance-form-status"></div>
				</form>
			</div>
		</div>
	</div>
</div>
