<?php
/**
 * Временный обход: *.bsigroup.ru отдаёт сертификат НУЦ Минцифры, а в цепочке
 * прислан старый Russian Trusted Sub CA (2022), не тот, которым подписан сертификат.
 * Бандл WordPress корня Минцифры не знает → cURL error 60.
 * Для запросов к *.bsigroup.ru подставляем свой набор: Root CA + Sub CA (2024).
 * Убрать, когда на online.bsigroup.ru поправят цепочку и на сервере будет корень Минцифры.
 */

add_filter('http_request_args', function ($args, $url) {
  $host = (string) wp_parse_url($url, PHP_URL_HOST);

  if ($host === 'bsigroup.ru' || str_ends_with($host, '.bsigroup.ru')) {
    $args['sslcertificates'] = get_template_directory() . '/inc/certs/russian-trusted-ca.pem';
  }

  return $args;
}, 10, 2);
