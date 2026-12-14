import IMask from "imask";
import MicroModal from "micromodal";
import { submitFormWithRecaptcha, RECAPTCHA_NOT_LOADED } from "./form-ajax.js";

const REQUEST_TITLES = {
  consult: "Получить консультацию",
  calc: "Запросить расчёт",
};

/**
 * Формы заявок по страхованию: консультация внизу страницы и модалка
 * #modal-insurance-request (консультация из шапки, расчёт из раздела «Цены»).
 */
export const initInsuranceForm = () => {
  document.querySelectorAll(".js-insurance-form").forEach(initForm);
  initRequestModal();
};

// Кнопки [data-insurance-request] открывают модалку с нужным заголовком и типом заявки
function initRequestModal() {
  const modal = document.getElementById("modal-insurance-request");
  if (!modal) return;

  document.addEventListener("click", (e) => {
    const btn = e.target.closest("[data-insurance-request]");
    if (!btn) return;

    const kind = REQUEST_TITLES[btn.dataset.insuranceRequest] ? btn.dataset.insuranceRequest : "consult";
    const title = modal.querySelector(".js-insurance-request-title");
    const kindInput = modal.querySelector(".js-insurance-request-kind");
    if (title) title.textContent = REQUEST_TITLES[kind];
    if (kindInput) kindInput.value = kind;

    MicroModal.show("modal-insurance-request", { awaitCloseAnimation: true, disableScroll: true });
  });
}

function initForm(form) {
  let phoneMaskInstance = null;

  // Инициализация маски телефона
  function initPhoneMask() {
    const phoneInput = form.querySelector('[name="tel"]');
    if (phoneInput && !phoneMaskInstance) {
      phoneMaskInstance = IMask(phoneInput, {
        mask: "+{7} (000) 000-00-00",
        lazy: false,
        placeholderChar: "_",
      });
    }
  }

  // Валидация формы
  function validateForm() {
    const errors = {};

    // Проверка имени (обязательно)
    const name = form.querySelector('[name="name"]');
    if (!name || !name.value.trim()) {
      errors.name = true;
    }

    // Проверка телефона (обязательно)
    const tel = form.querySelector('[name="tel"]');
    if (!tel || !tel.value.trim()) {
      errors.tel = true;
    } else {
      const phoneDigits = tel.value.replace(/\D/g, "");
      if (phoneDigits.length < 11) {
        errors.tel = true;
      }
    }

    const privacy = form.querySelector('[name="privacy_agreement"]');
    if (!privacy || !privacy.checked) {
      errors.privacy_agreement = true;
    }

    return errors;
  }

  // Показать ошибку поля
  function showFieldError(fieldName) {
    const inputEl = form.querySelector(`[name="${fieldName}"]`);
    if (inputEl) {
      const inputItem = inputEl.closest(".input-item");
      if (inputItem) {
        inputItem.classList.add("err");
      }
    }
  }

  // Очистить все ошибки
  function clearErrors() {
    form.querySelectorAll(".input-item.err").forEach((el) => {
      el.classList.remove("err");
    });

    const statusEl = form.querySelector(".js-insurance-form-status");
    if (statusEl) {
      statusEl.textContent = "";
      statusEl.className = "js-insurance-form-status";
    }
  }

  // Очистить ошибку конкретного поля
  function clearFieldError(fieldName) {
    const inputEl = form.querySelector(`[name="${fieldName}"]`);
    if (inputEl) {
      const inputItem = inputEl.closest(".input-item");
      if (inputItem) {
        inputItem.classList.remove("err");
      }
    }
  }

  // Показать статус
  function showStatus(message, type) {
    const statusEl = form.querySelector(".js-insurance-form-status");
    if (statusEl) {
      statusEl.textContent = message;
      statusEl.className = `js-insurance-form-status form-status ${type}`;
    }
  }

  // Скролл к первому полю с ошибкой
  function scrollToFirstError() {
    const firstErrorField = form.querySelector(".input-item.err");

    if (firstErrorField && !form.closest(".modal")) {
      const offsetTop = firstErrorField.getBoundingClientRect().top + window.pageYOffset - 100;
      window.scrollTo({
        top: offsetTop,
        behavior: "smooth",
      });
    }
  }

  // Обработчик отправки формы
  form.addEventListener("submit", async (e) => {
    e.preventDefault();

    // Очищаем все предыдущие ошибки
    clearErrors();

    // Валидация перед отправкой
    const errors = validateForm();

    if (Object.keys(errors).length > 0) {
      // Показываем все ошибки
      Object.keys(errors).forEach((field) => {
        showFieldError(field);
      });

      showStatus("Заполните обязательные поля", "error");

      // Скролл к первому полю с ошибкой
      setTimeout(() => {
        scrollToFirstError();
      }, 200);

      return;
    }

    showStatus("Отправка...", "loading");

    // Блокируем кнопку
    const submitBtn = form.querySelector('button[type="submit"]');
    const originalBtnText = submitBtn ? submitBtn.textContent : "";
    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.textContent = "Отправка...";
    }

    // Собираем данные формы
    const formData = new FormData(form);

    // Добавляем action для AJAX
    formData.append("action", "insurance_form");

    try {
      const result = await submitFormWithRecaptcha(formData, {
        debug: false,
      });

      if (result.success) {
        if (typeof ym !== "undefined") {
          ym(108341897, "reachGoal", "insurance_form_submitted");
        }
        form.reset();
        clearErrors();

        // Форма в модалке: закрываем её перед модалкой успеха
        if (form.closest("#modal-insurance-request")) {
          MicroModal.close("modal-insurance-request");
        }

        // Открываем модалку успеха с небольшой задержкой
        setTimeout(() => {
          MicroModal.show("modal-insurance-success", {
            awaitCloseAnimation: true,
          });

          // Авто-закрытие через 2 секунды
          setTimeout(() => {
            MicroModal.close("modal-insurance-success");
          }, 2000);
        }, 300);
      } else {
        // Показываем ошибки полей
        if (result.data && result.data.errors) {
          clearErrors();

          const errorFields = Object.keys(result.data.errors);
          errorFields.forEach((field) => {
            showFieldError(field);
          });
        }
        showStatus(result.data?.errors?.recaptcha || result.data?.message || "Ошибка отправки", "error");

        // Скролл к первому полю с ошибкой
        setTimeout(() => {
          scrollToFirstError();
        }, 200);
      }
    } catch (error) {
      if (error.message === RECAPTCHA_NOT_LOADED) {
        showStatus("Подождите, загрузка проверки…", "loading");
        return;
      }
      console.error("Insurance form error:", error);
      showStatus("Ошибка сети", "error");
    } finally {
      // Разблокируем кнопку
      if (submitBtn) {
        submitBtn.disabled = false;
        submitBtn.textContent = originalBtnText;
      }
    }
  });

  // Инициализация автоматической очистки ошибок при изменении значений
  function initErrorAutoClear() {
    const inputFields = form.querySelectorAll('input[type="text"], input[type="tel"]');
    inputFields.forEach((input) => {
      input.addEventListener("input", () => {
        const fieldName = input.getAttribute("name") || input.getAttribute("id");
        if (fieldName) {
          clearFieldError(fieldName);
        }
      });
    });

    const privacyAgree = form.querySelector('[name="privacy_agreement"]');
    if (privacyAgree) {
      privacyAgree.addEventListener("change", () => clearFieldError("privacy_agreement"));
    }
  }

  // Инициализация всех компонентов
  initPhoneMask();
  initErrorAutoClear();
}
