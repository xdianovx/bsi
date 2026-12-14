<?php
/**
 * Форма консультации по страхованию + модалка успеха.
 *
 * get_template_part('template-parts/insurance/consultation-form', null, [
 *   'insurance_title' => 'Страхование багажа', // подставляется в поле «Тип страхования»
 * ]);
 *
 * JS (js/modules/forms/insurance-form.js) работает со всеми .js-insurance-form на странице:
 * эта форма и модалка «Запросить расчёт» (template-parts/insurance/calc-modal.php).
 *
 * @package bsi
 */

declare(strict_types=1);

$insurance_title = isset($args['insurance_title']) ? (string) $args['insurance_title'] : '';
?>

<section class="insurance-consultation" id="insurance-consultation">
	<div class="container">
		<div class="insurance-consultation__card">
			<div class="insurance-consultation__intro">
				<h2 class="insurance-consultation__title">Бесплатная консультация</h2>
				<p class="insurance-consultation__descr">
					Оставьте заявку — проконсультируем по условиям полиса и поможем оформить
				</p>
			</div>

			<form action="" class="insurance-consultation__form js-insurance-form" novalidate>
				<div class="insurance-consultation__row">
					<div class="input-item input-item--stacked">
						<label for="insurance_name">Имя <span class="insurance-consultation__req">*</span></label>
						<input type="text" name="name" id="insurance_name" autocomplete="name" placeholder="Ваше имя">
					</div>

					<div class="input-item input-item--stacked">
						<label for="insurance_phone">Телефон <span class="insurance-consultation__req">*</span></label>
						<input type="tel" name="tel" id="insurance_phone" autocomplete="tel" placeholder="+7 (___) ___-__-__">
					</div>
				</div>

				<div class="insurance-consultation__row">
					<div class="input-item input-item--stacked">
						<label for="insurance_type">Тип страхования</label>
						<input type="text" name="insurance_type" id="insurance_type" placeholder="Например, медицинская"
							value="<?php echo esc_attr($insurance_title); ?>">
					</div>

					<div class="input-item input-item--stacked">
						<label for="insurance_date">Дата поездки</label>
						<input type="text" name="date" id="insurance_date" placeholder="Когда едете">
					</div>
				</div>

				<?php
				if (function_exists('bsi_render_privacy_consent_checkbox')) {
					bsi_render_privacy_consent_checkbox([
						'variant' => 'input-item',
						'checkbox_id' => 'insurance-privacy',
						'wrapper_class' => '',
						'html_required' => true,
					]);
				}
				?>

				<button type="submit" class="btn btn-accent insurance-consultation__submit">
					Отправить заявку
				</button>

				<div class="js-insurance-form-status"></div>
			</form>
		</div>
	</div>
</section>

<!-- Модалка успеха -->
<div class="modal micromodal-slide" id="modal-insurance-success" aria-hidden="true">
	<div class="modal__overlay" tabindex="-1" data-micromodal-close>
		<div class="modal__container modal-program-booking-success" role="dialog" aria-modal="true">
			<div class="modal__content modal-program-booking-success__content">
				<div class="modal-program-booking-success__icon">
					<svg width="64" height="64" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
						<circle cx="32" cy="32" r="32" fill="#4CAF50" />
						<path d="M20 32L28 40L44 24" stroke="white" stroke-width="4" stroke-linecap="round"
							stroke-linejoin="round" />
					</svg>
				</div>
				<h3 class="modal-program-booking-success__title">Заявка отправлена!</h3>
				<p class="modal-program-booking-success__text">Мы свяжемся с вами в ближайшее время</p>
			</div>
		</div>
	</div>
</div>
