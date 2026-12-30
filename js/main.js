import "./modules/fetch-formdata-fallback";
import { Fancybox } from "@fancyapps/ui";
import { gtmSearch } from "./modules/gtm-search";
import { initGtmSearchMobile } from "./modules/gtm-search-mobile";
import { fitForm } from "./modules/forms/fit-form";
import { visaForm } from "./modules/forms/visa-form";
import { initInsuranceForm } from "./modules/forms/insurance-form";
import { initSingleVisaForm } from "./modules/forms/single-visa-form";
import { initBsimiceConsultationForm } from "./modules/forms/bsimice-consultation-form";
import { sliders } from "./modules/sliders";
import { phoneMask } from "./modules/forms/phone-mask";
import MicroModal from "micromodal";
import { tabs } from "./modules/tabs";
import header, { initCurrency } from "./modules/currency";
import { initNewsFilter } from "./modules/ajax/news-sort";
import { promoPageAjax } from "./modules/ajax/promo-sort";
import { burger, mobileNavAccordion } from "./modules/burger";
import { initResortHotelsAjax } from "./modules/ajax/resort-hotels";
import { initHotelsApiCatalog } from "./modules/ajax/hotels-api-catalog";
import { initHotelsPrices } from "./modules/ajax/hotels-prices";
import { initHotelsMap } from "./modules/hotels-map";
import { initAccordion } from "./modules/accordition";
import { initGalleryShowAll } from "./modules/gallery-show-all";
import { initCountryToursFilters } from "./modules/ajax/country-tours";
import { initEventToursFilters } from "./modules/ajax/event-tours";
import { initEventSinglePage } from "./modules/event-single";
import { initAwardsPage } from "./modules/awards-page";
import { initEventOffer } from "./modules/event-offer";
import { initCrosstourEvent } from "./modules/crosstour-event";
import { initCrosstourCards } from "./modules/crosstour-cards";
import { initCountryAside } from "./modules/country-aside";
import { initPageToc } from "./modules/page-toc";
import { initPopularHotelsSlider } from "./modules/popular-hotels-section";
import { initPopularToursSlider } from "./modules/popular-tours-section";
import { initPopularEducationSlider } from "./modules/popular-education-section";
import { initPopularEventToursSlider } from "./modules/popular-event-tours-section";
import { archiveProjects } from "./modules/ajax/archive-projects";
import { tourPrices } from "./modules/tour-prices";
import { initEducationFilter } from "./modules/ajax/education-filter";
import { initCountryEducationFilters } from "./modules/ajax/country-education";
import { initToursFilter } from "./modules/ajax/tours-filter";
import { initExcursionsFilter } from "./modules/ajax/excursions";
import { initSingleEducationPrograms } from "./modules/ajax/single-education-programs";
import { initEducationProgramForm } from "./modules/forms/education-program-form";
import { initEventTicketForm } from "./modules/forms/event-ticket-form";
import { initExcursionBookingForm } from "./modules/forms/excursion-booking-form";
import { initTourBookingForm } from "./modules/forms/tour-booking-form";
import { initSightRequestForm } from "./modules/forms/sight-request-form";
import { initResortRequestForm } from "./modules/forms/resort-request-form";
import { initClaimCheckForm } from "./modules/forms/claim-check-form";
import { initVacancyApplyForm } from "./modules/forms/vacancy-apply-form";
import { initAgencyEventRegForm } from "./modules/forms/agency-event-reg-form";
import { initMaintenanceModal } from "./modules/maintenance-modal";
import { initBonusMarquee } from "./modules/bonus-marquee";
import { initMaps } from "./modules/maps";
import { initHotelsLanding } from "./modules/hotels-landing";
import { initHotelOffers, initHotelNav, initHotelGroups, initHotelSections, initHotelGallerySwipe } from "./modules/hotel-offers";
import { initHotelTripadvisor } from "./modules/hotel-tripadvisor";
import { initHotelRequestForm } from "./modules/forms/hotel-request-form";
import { initSightsMap } from "./modules/sights-map";
import { initSightsFilters } from "./modules/sights-filters";
import { EducationCurrencySwitcher } from "./modules/education-currency-switcher";

import { initCookieConsent } from "./modules/cookie-consent";
import { initYmContentParams } from "./modules/ym-content-params";

function initYmReachGoals() {
  const isVisaPage =
    document.body.classList.contains("page-template-page-visa-php") || document.body.classList.contains("page-template-page-visa");
  if (isVisaPage && typeof ym === "function") {
    ym(108341897, "reachGoal", "page-visa");
  }

  const subscribeForm = document.querySelector(".subscribe-section__form");
  if (subscribeForm) {
    subscribeForm.addEventListener("submit", () => {
      if (typeof ym === "function") {
        ym(108341897, "reachGoal", "newsletter_subscribed");
      }
    });
  }

  document.addEventListener("click", (e) => {
    const link = e.target.closest(".js-education-link");
    if (!link || typeof ym !== "function") return;

    // Названия видны в отчёте Метрики «Параметры визитов»
    const place = link.dataset.placement === "mobile-menu" ? "Мобильное меню" : "Шапка";
    ym(108341897, "reachGoal", "education_header_click", {
      "Кнопка «Образование за рубежом»": place,
    });
  });

  document.addEventListener("click", (e) => {
    const link = e.target.closest("a.social-item");
    if (!link || typeof ym !== "function") return;

    let network = "unknown";
    const href = link.getAttribute("href") || "";

    if (link.classList.contains("--tg") || href.includes("t.me")) {
      network = "telegram";
    } else if (link.classList.contains("--vk") || href.includes("vk.com")) {
      network = "vk";
    } else if (link.classList.contains("--max") || href.includes("max.ru")) {
      network = "max";
    }

    const location = link.closest("header")
      ? "header"
      : link.closest("footer")
      ? "footer"
      : link.closest(".subscribe-section")
      ? "subscribe"
      : link.closest(".single-promo__ended")
      ? "promo-ended"
      : "other";

    ym(108341897, "reachGoal", "social_click", {
      network: {
        [network]: {
          location: location,
        },
      },
    });
  });
}

window.addEventListener("DOMContentLoaded", () => {
  initYmReachGoals();
  initCookieConsent();
  initYmContentParams();

  burger();
  mobileNavAccordion();
  MicroModal.init();

  Fancybox.bind("[data-fancybox]", {});
  const datepick = document.querySelector('input[name="daterange"]');

  if (datepick) {
  }
  initAccordion();
  initGalleryShowAll();
  initHotelOffers();
  initHotelNav();
  initHotelGroups();
  initHotelSections();
  initHotelsLanding();
  initHotelGallerySwipe();
  initHotelTripadvisor();
  initHotelRequestForm();
  initHotelsApiCatalog();
  initHotelsPrices();
  // Скрипт карт стоит в разметке и к этому моменту загружен. Ждать load нельзя:
  // одна медленная картинка задерживала бы карту.
  initHotelsMap();
  initCurrency();
  tabs(".tabs", ".tab-button", ".tab-content__item");
  sliders();
  fitForm();
  visaForm();
  initInsuranceForm();
  initSingleVisaForm();
  initBsimiceConsultationForm();
  initGtmSearchMobile();
  gtmSearch();
  phoneMask();
  initNewsFilter();
  promoPageAjax();
  initResortHotelsAjax();
  initCountryToursFilters();
  initEventToursFilters();
  initEventSinglePage();
  initAwardsPage();
  initCountryAside();
  initPageToc();
  initPopularHotelsSlider();
  initPopularToursSlider();
  initPopularEducationSlider();
  initPopularEventToursSlider();
  archiveProjects();
  tourPrices();
  initEducationFilter();
  initToursFilter();
  initExcursionsFilter();
  initCountryEducationFilters();
  initSingleEducationPrograms();
  initEducationProgramForm();
  EducationCurrencySwitcher.init();
  initEventTicketForm();
  initEventOffer();
  initCrosstourEvent();
  initCrosstourCards();
  initExcursionBookingForm();
  initTourBookingForm();
  initSightRequestForm();
  initResortRequestForm();
  initSightsFilters();
  initClaimCheckForm();
  initVacancyApplyForm();
  initAgencyEventRegForm();
  initBonusMarquee();
  // API Яндекс.Карт подключён отдельным тегом в footer — модули сами ждут глобал
  initMaps();
  initSightsMap();

  // Инициализация модального окна предупреждения
  if (window.maintenanceModal) {
    initMaintenanceModal(window.maintenanceModal);
  }
});
