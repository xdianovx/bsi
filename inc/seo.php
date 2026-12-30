<?php
/**
 * SEO: Meta-теги для виртуальных страниц стран и CPT fallback.
 *
 * Проблема: 9 подстраниц вида /country/{slug}/tours/ и т.д. используют
 * template_redirect + exit, и Yoast не может определить контекст —
 * выдаёт дубль title страны или пустой title.
 *
 * Решение: перехватываем фильтры Yoast (wpseo_title, wpseo_metadesc,
 * wpseo_canonical, wpseo_opengraph_*) и генерируем корректные мета-теги.
 * Также добавляем fallback через document_title_parts на случай
 * деактивации Yoast.
 */

/**
 * Путь текущего запроса без слешей по краям и без подкаталога установки.
 */
function bsi_seo_request_path(): string
{
    $path = trim((string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/');

    $home_path = trim((string) wp_parse_url(home_url(), PHP_URL_PATH), '/');
    if ($home_path !== '' && strpos($path, $home_path . '/') === 0) {
        $path = substr($path, strlen($home_path) + 1);
    } elseif ($home_path !== '' && $path === $home_path) {
        $path = '';
    }

    return $path;
}

function bsi_seo_virtual_sections(): array
{
    return [
        'country_tours'       => ['label' => 'Туры',            'slug' => 'tours'],
        'country_hotels'      => ['label' => 'Отели',           'slug' => 'hotel'],
        'country_promos'      => ['label' => 'Акции',           'slug' => 'promo'],
        'country_resorts'     => ['label' => 'Курорты',         'slug' => 'kurorty'],
        'country_memo'        => ['label' => 'Памятка туристу', 'slug' => 'pamyatka'],
        'country_entry_rules' => ['label' => 'Правила въезда',  'slug' => 'pravila-vyezda'],
        'country_education'   => ['label' => 'Обучение',        'slug' => 'obuchenie'],
        'country_visa'        => ['label' => 'Виза',            'slug' => 'visa'],
        'country_news'        => ['label' => 'Новости',         'slug' => 'novosti'],
        'country_excursions'  => ['label' => 'Экскурсии',       'slug' => 'ekskursii'],
        'country_sights'      => ['label' => 'Достопримечательности', 'slug' => 'dostoprimechatelnosti'],
        'country_events'      => ['label' => 'Событийные туры', 'slug' => 'sobytiynye-tury'],
        'country_deposits'    => ['label' => 'Депозиты в отелях', 'slug' => 'depozity'],
        'country_transfers'   => ['label' => 'Трансферы',       'slug' => 'transfery'],
    ];
}

/**
 * Определяет виртуальную подстраницу страны по query vars.
 * Результат кешируется на время запроса.
 *
 * @return array{qv: string, label: string, slug: string, country: WP_Post|null}|null
 */
function bsi_seo_detect_virtual_page(): ?array
{
    static $result = false;

    if ($result !== false) {
        return $result;
    }

    $result = null;

    /* На 404 (раздел есть в роутере, но контента для страны нет) SEO-мета
       виртуального раздела не нужна — иначе «ненайденная» страница получает
       осмысленный title и canonical. */
    if (is_404()) {
        return $result;
    }

    foreach (bsi_seo_virtual_sections() as $qv => $info) {
        $val = (string) get_query_var($qv);
        if ($val === '') {
            continue;
        }

        $country = get_page_by_path($val, OBJECT, 'country');

        $result = [
            'qv'      => $qv,
            'label'   => $info['label'],
            'slug'    => $info['slug'],
            'country' => ($country instanceof WP_Post) ? $country : null,
        ];
        break;
    }

    return $result;
}

/**
 * Свои title и description каталога туров: slug страны → тексты.
 * Обкатываем на Китае (issue #193), дальше — по результату в выдаче.
 *
 * @return array{title: string, description: string}|null
 */
function bsi_seo_country_tours_meta(array $vp): ?array
{
    if ($vp['qv'] !== 'country_tours' || !$vp['country']) {
        return null;
    }

    $map = [
        'kitaj' => [
            'title'       => 'Туры в Китай: цены и даты',
            'description' => 'Экскурсионные туры в Китай от туроператора BSI Group: Пекин, Шанхай, Сиань, Чжанцзяцзе. Маршруты, даты заездов, цены и что включено. Бронирование онлайн.',
        ],
    ];

    return $map[$vp['country']->post_name] ?? null;
}

function bsi_seo_virtual_title(?array $vp): string
{
    if (!$vp || !$vp['country']) {
        return '';
    }

    $site = get_bloginfo('name');

    /* Депозиты — заголовок естественной фразой в родительном падеже:
       «Депозиты в отелях Китая: размер залога и возврат | BSI Group». */
    if ($vp['qv'] === 'country_deposits') {
        $genitive = function_exists('bsi_country_genitive_title')
            ? bsi_country_genitive_title((int) $vp['country']->ID)
            : '';

        if ($genitive !== '') {
            return 'Депозиты в отелях ' . $genitive . ': размер залога и возврат | ' . $site;
        }
    }

    $tours_meta = bsi_seo_country_tours_meta($vp);
    $title = $tours_meta
        ? $tours_meta['title']
        : $vp['country']->post_title . ' — ' . $vp['label'];

    /* Страницы пагинации с одинаковым title поисковик считает дублями. */
    $paged = (int) get_query_var('paged');
    if ($paged > 1) {
        $title .= ' — страница ' . $paged;
    }

    return $title . ' | ' . $site;
}

/**
 * Выбирает предлог «в» или «во» по началу слова:
 * во Францию, во Вьетнам, но в Венгрию, в Италию.
 */
function bsi_seo_preposition_v(string $word): string
{
    $word = trim($word);
    if ($word === '') {
        return 'в';
    }

    $first = mb_strtolower(mb_substr($word, 0, 1));
    if ($first !== 'в' && $first !== 'ф') {
        return 'в';
    }

    $second = mb_strtolower(mb_substr($word, 1, 1));
    $vowels = ['а', 'е', 'ё', 'и', 'о', 'у', 'ы', 'э', 'ю', 'я'];

    return in_array($second, $vowels, true) ? 'в' : 'во';
}

function bsi_seo_virtual_description(?array $vp): string
{
    if (!$vp || !$vp['country']) {
        return '';
    }

    $tours_meta = bsi_seo_country_tours_meta($vp);
    if ($tours_meta) {
        return $tours_meta['description'];
    }

    $n = $vp['country']->post_title;

    // Конструкции «Туры в …» требуют винительного падежа: «в Италию»,
    // а не «в Италия». Названия после двоеточия остаются именительными.
    $acc = $n;
    if (function_exists('bsi_country_accusative_title')) {
        $resolved = trim((string) bsi_country_accusative_title((int) $vp['country']->ID));
        if ($resolved !== '') {
            $acc = $resolved;
        }
    }

    $v = bsi_seo_preposition_v($acc);

    $map = [
        'country_tours'       => "Туры {$v} {$acc} от туроператора BSI Group: пляжный отдых, экскурсионные и комбинированные программы. Подбор тура, актуальные цены, бронирование онлайн.",
        'country_hotels'      => "Отели: {$n}. Каталог с описаниями, фото, рейтингами и удобствами. Подбор отеля под даты и бюджет, бронирование от туроператора BSI Group.",
        'country_promos'      => "Акции и спецпредложения на туры {$v} {$acc}: скидки на отели, раннее бронирование, сезонные предложения. Актуальные цены от BSI Group.",
        'country_resorts'     => "Курорты: {$n}. Описания курортов, пляжи, лучшие отели и особенности отдыха. Поможем выбрать курорт под ваши задачи — BSI Group.",
        'country_memo'        => "Памятка туристу: {$n}. Валюта, транспорт, связь, местные обычаи и полезные советы перед поездкой от туроператора BSI Group.",
        'country_entry_rules' => "Правила въезда {$v} {$acc}: актуальные требования, необходимые документы, визовый режим и ограничения. Информация от туроператора BSI Group.",
        'country_education'   => "Обучение за рубежом: {$n}. Языковые школы, детские лагеря и программы для взрослых. Подбор программы, стоимость и подача заявки — BSI Group.",
        'country_visa'        => "Оформление визы: {$n}. Список документов, сроки и стоимость, порядок подачи. Визовая поддержка для туристов и агентств от BSI Group.",
        'country_news'        => "Новости: {$n}. Изменения правил въезда, спецпредложения, открытие направлений и полезная информация от туроператора BSI Group.",
        'country_excursions'  => "Экскурсии {$v} {$acc}: программы, расписание, цены и продолжительность. Индивидуальные и групповые — бронирование от туроператора BSI Group.",
        'country_events'      => "Событийные туры {$v} {$acc}: поездки на концерты, спортивные матчи и фестивали. Билеты, отель и трансферы под ключ от туроператора BSI Group.",
        'country_deposits'    => "Депозиты в отелях: {$n}. Размер залога при заселении, способы оплаты и порядок возврата. Полезная информация для туристов от BSI Group.",
        'country_transfers'   => "Трансферы: {$n}. Встреча в аэропорту, трансфер до отеля и обратно, индивидуальные и групповые поездки. Бронирование от туроператора BSI Group.",
    ];

    return $map[$vp['qv']] ?? '';
}

function bsi_seo_virtual_canonical(?array $vp): string
{
    if (!$vp || !$vp['country']) {
        return '';
    }

    $url = trailingslashit(
        home_url('/country/' . $vp['country']->post_name . '/' . $vp['slug'])
    );

    // У страниц пагинации canonical должен указывать на них самих:
    // иначе поисковик считает их копией первой страницы и не доходит
    // до остальных туров каталога.
    $paged = (int) get_query_var('paged');
    if ($paged > 1) {
        $url = trailingslashit($url . 'page/' . $paged);
    }

    return $url;
}

// ── Yoast: <title> ──────────────────────────────────────────

add_filter('wpseo_title', function ($title): string {
    $title = (string) $title;
    $vp = bsi_seo_detect_virtual_page();
    $custom = bsi_seo_virtual_title($vp);

    return $custom !== '' ? $custom : $title;
});

// Заголовок главной собирался из названия страницы («Главная — BSI»,
// 13 символов) и не содержал ни одного запроса, по которым сайт ищут.
// Заданный вручную в Yoast заголовок в приоритете.

add_filter('wpseo_title', function ($title): string {
    if (!is_front_page()) {
        return (string) $title;
    }

    $front_id = (int) get_option('page_on_front');
    $manual = $front_id
        ? trim((string) get_post_meta($front_id, '_yoast_wpseo_title', true))
        : '';

    if ($manual !== '') {
        return (string) $title;
    }

    return 'BSI Group — туроператор: туры, отели, образование за рубежом, визы';
}, 20);

// ── Fallback-описания для страниц без контента в post_content ──
// Лендинги (page-*.php) собраны в шаблонах, поэтому автогенерация
// из post_content для них ничего не даёт. Ключ — путь страницы
// (get_page_uri), значение — готовое описание.

function bsi_seo_page_descriptions(): array
{
    return [
        'tury' => 'Туры от туроператора BSI Group: пляжный отдых, экскурсионные и комбинированные программы по всему миру. Подбор тура, актуальные цены, бронирование.',
        'turagenstvam' => 'Раздел для турагентств BSI Group: агентский договор, документы, обучение, вебинары и рекламные туры. Условия и начало сотрудничества.',
        'novosti' => 'Новости туроператора BSI Group: направления, спецпредложения, изменения правил въезда и события отрасли.',
        'akczii' => 'Акции и спецпредложения на туры от BSI Group: скидки на отели, раннее бронирование, сезонные предложения.',
        'akczii/arhiv-akczij' => 'Архив завершённых акций и спецпредложений туроператора BSI Group.',
        'vizy' => 'Оформление виз с BSI Group: список документов, сроки и стоимость по странам. Визовая поддержка для туристов и агентств.',
        'strahovanie' => 'Страхование путешественников от BSI Group: медицинские полисы, страховка от невыезда, условия и стоимость.',
        'obrazovanie-za-rubezhom' => 'Образование за рубежом с BSI Group: языковые школы, детские лагеря, программы для взрослых. Подбор программы и подача заявки.',
        'sobytiynye-tury' => 'Туры на концерты, Гран-при Формулы-1, футбольные матчи и фестивали по всему миру. Билеты, перелёт, отель и трансферы под ключ от туроператора BSI Group.',
        'gde-kupit' => 'Где купить туры BSI Group: список офисов и агентств-партнёров по городам России.',
        'bonusnaya-programma' => 'Бонусная программа BSI Group для турагентств: условия начисления, размер комиссии и порядок выплат.',
        'fit' => 'Индивидуальные туры FIT от BSI Group: маршрут под запрос, подбор отелей, экскурсий и трансферов.',
        'business' => 'Деловой туризм BSI Group: организация бизнес-поездок, MICE-мероприятий, корпоративных программ.',
        'business/bsimice' => 'BSI MICE: организация корпоративных мероприятий, конференций, инсентив-туров и деловых поездок под ключ.',
        'business/biznes-trevel' => 'Бизнес-тревел от BSI Group: командировки, авиабилеты, отели и трансферы для корпоративных клиентов.',
        'turistam' => 'Полезная информация для туристов от BSI Group: памятки, правила въезда, документы и порядок оплаты туров.',
        'country' => 'Страны и направления BSI Group: туры, отели, курорты, визы и правила въезда по каждой стране.',
        'kontakty' => 'Контакты туроператора BSI Group: адреса офисов, телефоны, электронная почта и режим работы.',
        'o-nas' => 'О туроператоре BSI Group: направления работы, опыт и команда компании.',
        'o-kompanii' => 'О компании BSI Group: история, направления деятельности и принципы работы туроператора.',
        'nagrady' => 'Награды и достижения туроператора BSI Group за годы работы на туристическом рынке.',
        'vakansii' => 'Вакансии BSI Group: открытые позиции в туроператорской компании и условия работы.',
        'finobespechenie' => 'Финансовое обеспечение туроператора BSI Group: реестровые сведения, договоры и гарантии.',
        'sposoby-oplaty' => 'Способы оплаты туров BSI Group: банковская карта, безналичный расчёт, оплата в офисе.',
        'agentskij-dogovor' => 'Агентский договор BSI Group: условия сотрудничества и порядок заключения договора с турагентством.',
        'nachalo-sotrudnichestva' => 'Начало сотрудничества с BSI Group: порядок подключения турагентства, документы и первые шаги.',
        'priglashaem-k-sotrudnichestvu' => 'BSI Group приглашает к сотрудничеству турагентства и партнёров. Условия работы и контакты.',
        'gds-instrukcziya' => 'Инструкция по работе с системой бронирования GDS от BSI Group для агентств.',
        'zayavlenie-na-vozvrat' => 'Заявление на возврат денежных средств по туру BSI Group: бланк и порядок подачи.',
        'priem-i-vydacha-dokumentov' => 'Приём и выдача документов в офисе BSI Group: адрес, график работы и порядок обращения.',
        'elektronnyj-dokumentooborot' => 'Электронный документооборот с BSI Group: подключение, форматы и порядок обмена документами.',
    ];
}

/**
 * Описания для архивов CPT (ключ — post_type).
 */
function bsi_seo_archive_descriptions(): array
{
    return [
        'hotel' => 'Каталог отелей BSI Group: описания, фото, рейтинги, питание и удобства. Подбор отеля по стране, курорту и категории, цены и бронирование.',
        'education' => 'Программы образования за рубежом от BSI Group: языковые курсы, школы и лагеря. Подбор по стране, возрасту и программе.',
        'documentation' => 'Материалы для турагентств BSI Group: агентский договор и документы, инструкции по бронированию, обучение, вебинары и расписание мероприятий.',
        'news' => 'Новости туроператора BSI Group: новые направления и спецпредложения, изменения правил въезда, события отрасли и анонсы для турагентств.',
        'promo' => 'Акции и спецпредложения на туры от BSI Group: скидки на отели, раннее бронирование и сезонные предложения. Актуальные акции с датами и условиями.',
        'excursion' => 'Экскурсии от BSI Group по всему миру: обзорные и тематические программы, расписание, продолжительность, цены и бронирование онлайн.',
        'tour' => 'Туры от туроператора BSI Group: пляжный отдых, экскурсионные и комбинированные программы по всему миру. Направления, даты, цены и бронирование.',
        'country' => 'Страны и направления BSI Group: по каждой стране — туры, отели и курорты, визы и правила въезда, экскурсии и памятки для туристов.',
        'project' => 'Проекты BSI Group: реализованные корпоративные мероприятия, конференции и инсентив-поездки. Примеры программ и организации поездок под ключ.',
        'insurance' => 'Страхование путешественников от BSI Group: медицинские полисы, страховка от невыезда и от несчастного случая. Программы, покрытие и стоимость.',
        'visa' => 'Визовая поддержка BSI Group: оформление виз по странам, список документов, сроки рассмотрения и стоимость. Помощь туристам и турагентствам.',
        'agency_event' => 'Мероприятия BSI Group для турагентств: вебинары, семинары и воркшопы, отраслевые события и рекламные туры. Расписание ближайших дат и регистрация.',
    ];
}

/**
 * Обрезает описание до длины, которую показывают поисковики.
 *
 * Описания страниц стран доходили до 1555 символов: Yoast берёт текст
 * из контента целиком, а в выдаче видно около 160.
 */
function bsi_seo_trim_description(string $text, int $max = 170): string
{
    $text = trim(preg_replace('/\s+/', ' ', $text));

    if ($text === '' || mb_strlen($text) <= $max) {
        return $text;
    }

    $cut = mb_substr($text, 0, $max);
    $space = mb_strrpos($cut, ' ');
    if ($space !== false && $space > $max * 0.6) {
        $cut = mb_substr($cut, 0, $space);
    }

    // rtrim() режет байты, а не символы: тире «—» в списке (E2 80 94)
    // отрывало хвост от кириллической буквы, строка переставала быть
    // валидным UTF-8, и esc_attr() отдавал пустоту — описание Кипра
    // выводилось как content="". Тот же набор символов, но посимвольно.
    $cut = preg_replace('/[\s\p{Pd}.,;:]+$/u', '', $cut);

    return $cut . '…';
}

/**
 * Нормализует текст в описание нужной длины.
 */
function bsi_seo_prepare_description(string $text): string
{
    $text = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags(strip_shortcodes($text))));

    if ($text === '') {
        return '';
    }

    return wp_trim_words($text, 30, '…');
}

/**
 * Подбирает description для контекстов, где Yoast оставляет пустое значение:
 * главная, страницы-лендинги, архивы CPT, таксономии.
 */
function bsi_seo_fallback_description(): string
{
    if (is_front_page()) {
        return 'BSI Group — туроператор с 1990 года: туры по всему миру, отели, образование за рубежом, визы и страхование. Подбор и бронирование для туристов и агентств.';
    }

    if (is_singular()) {
        $post = get_queried_object();
        if (!($post instanceof WP_Post)) {
            return '';
        }

        $public_types = [
            'page', 'post',
            'tour', 'hotel', 'country', 'news', 'event', 'education',
            'promo', 'visa', 'insurance', 'project',
            'agency_event', 'documentation', 'excursion', 'vacancy',
        ];
        if (!in_array($post->post_type, $public_types, true)) {
            return '';
        }

        // Для лендингов готовое описание точнее обрезка контента шаблона.
        if ($post->post_type === 'page') {
            $uri = untrailingslashit((string) get_page_uri($post));
            $map = bsi_seo_page_descriptions();
            if (isset($map[$uri])) {
                return $map[$uri];
            }
        }

        // У вакансии основной текст лежит в ACF-списках, post_content часто пуст —
        // описание собираем из параметров, иначе получаем дубли по всем вакансиям.
        if ($post->post_type === 'vacancy' && function_exists('bsi_vacancy_salary_label')) {
            $parts = [];
            $schedule = trim((string) get_field('schedule', $post->ID));
            if ($schedule !== '') {
                $parts[] = $schedule;
            }
            $parts[] = 'зарплата ' . mb_strtolower(bsi_vacancy_salary_label((int) $post->ID));

            return sprintf(
                'Вакансия «%s» в BSI Group: %s. Обязанности, требования и форма отклика.',
                trim(wp_strip_all_tags(get_the_title($post))),
                implode(', ', $parts)
            );
        }

        $text = bsi_seo_prepare_description((string) $post->post_excerpt);
        if ($text === '') {
            $text = bsi_seo_prepare_description((string) $post->post_content);
        }

        // Записи из общих серий (туры одной линейки, программы одной
        // школы) начинаются одинаковым текстом — обрезка даёт дубли.
        // Заголовок у них уникален: содержит длительность, города и
        // сезон, поэтому ставим его в начало описания.
        if (in_array($post->post_type, ['tour', 'education', 'excursion', 'event'], true)) {
            $prefix = trim(wp_strip_all_tags(get_the_title($post)));
            if ($prefix !== '') {
                $text = ($text === '')
                    ? $prefix . ' — туроператор BSI Group.'
                    : $prefix . '. ' . wp_trim_words($text, 22, '…');
            }
        }

        if ($text !== '') {
            return $text;
        }

        return get_the_title($post) . ' — туроператор BSI Group.';
    }

    if (is_post_type_archive()) {
        $queried_type = get_query_var('post_type');
        if (is_array($queried_type)) {
            $queried_type = reset($queried_type);
        }
        $post_type = (string) $queried_type;

        $map = bsi_seo_archive_descriptions();
        if (isset($map[$post_type])) {
            return $map[$post_type];
        }

        $obj = get_post_type_object($post_type);
        if ($obj) {
            return $obj->labels->name . ' — туроператор BSI Group.';
        }
    }

    if (is_tax() || is_category() || is_tag()) {
        $term = get_queried_object();
        if ($term instanceof WP_Term) {
            $text = bsi_seo_prepare_description((string) $term->description);
            if ($text !== '') {
                return $text;
            }

            return $term->name . ' — подборка от туроператора BSI Group.';
        }
    }

    if (is_search()) {
        return 'Результаты поиска по сайту туроператора BSI Group.';
    }

    return '';
}

// ── Yoast: <meta name="description"> ───────────────────────

add_filter('wpseo_metadesc', function ($desc): string {
    $desc = (string) $desc;
    $vp = bsi_seo_detect_virtual_page();
    $custom = bsi_seo_virtual_description($vp);
    if ($custom !== '') {
        return $custom;
    }

    if ($desc !== '') {
        return bsi_seo_trim_description($desc);
    }

    return bsi_seo_trim_description(bsi_seo_fallback_description());
});

// ── Yoast: <link rel="canonical"> ──────────────────────────
// Приоритет 5 — до фильтра canonical в tour.php (приоритет 10)

add_filter('wpseo_canonical', function ($canonical): string {
    $canonical = (string) $canonical;
    $vp = bsi_seo_detect_virtual_page();
    $custom = bsi_seo_virtual_canonical($vp);

    return $custom !== '' ? $custom : $canonical;
}, 5);

// ── Canonical: записи, чей URL строится из страны ───────────
// У `excursion` и `sight` адрес собирается фильтром `post_type_link`
// из слага привязанной страны. Пока страна не заполнена, permalink —
// служебный `/?sight=slug`, и Yoast кеширует его в своей таблице
// indexables; закешированное значение переживает заполнение страны.
// Поэтому для этих типов canonical берём прямо из `get_permalink()`.
// Приоритет 6 — после виртуальных разделов (5), до остальных.

add_filter('wpseo_canonical', function ($canonical): string {
    if (!is_singular(['excursion', 'sight'])) {
        return (string) $canonical;
    }

    $permalink = get_permalink(get_queried_object_id());
    if ($permalink === false || strpos($permalink, '?') !== false) {
        return (string) $canonical;
    }

    return $permalink;
}, 6);

// ── Canonical: очистка GET-параметров фильтрации ────────────
// AJAX-фильтры (education, tours, events) добавляют ?sort=, ?region=
// и т.д. через replaceState — каждый вариант URL выглядит как
// отдельная страница. Canonical всегда должен указывать на чистый URL.
// Приоритет 20 — после всех остальных canonical-хэндлеров (virtual: 5, tour: 10).

add_filter('wpseo_canonical', function ($canonical): string {
    $canonical = (string) $canonical;
    if ($canonical === '') {
        return $canonical;
    }

    $clean = strtok($canonical, '?');
    if ($clean === false) {
        return $canonical;
    }

    $clean = trailingslashit($clean);

    /* Служебный адрес записи (/?sight=slug, /?excursion=slug) обрезкой
       превращается в голую главную — и запись склеивается с ней в индексе.
       Yoast берёт такой адрес из своей таблицы indexables, если та была
       заполнена до того, как у записи появилась страна: URL этих типов
       строится из слага страны фильтром `post_type_link`.
       На проде так потерялись 30 достопримечательностей Японии
       (wiki/docs/seo-audit-2026-09-14.md, C1). Для одиночной записи
       достоверный источник — `get_permalink()`, а не обрезанный URL. */
    if (is_singular() && untrailingslashit($clean) === untrailingslashit(home_url('/'))) {
        $permalink = get_permalink(get_queried_object_id());

        return $permalink !== false ? $permalink : $canonical;
    }

    return $clean;
}, 20);

// ── Yoast: Open Graph URL — аналогичная очистка ─────────────

add_filter('wpseo_opengraph_url', function ($url): string {
    $url = (string) $url;

    // На разделах страны Yoast видит контекст самой страны и ставил
    // og:url страницы страны, тогда как canonical указывает на раздел.
    // Расхождение этих адресов краулеры считают ошибкой.
    $vp = bsi_seo_detect_virtual_page();
    $custom = bsi_seo_virtual_canonical($vp);
    if ($custom !== '') {
        return $custom;
    }

    if ($url === '') {
        return $url;
    }

    $clean = strtok($url, '?');

    return ($clean !== false) ? trailingslashit($clean) : $url;
});

// ── Yoast: Open Graph title ─────────────────────────────────

add_filter('wpseo_opengraph_title', function ($title): string {
    $title = (string) $title;
    $vp = bsi_seo_detect_virtual_page();
    $custom = bsi_seo_virtual_title($vp);

    return $custom !== '' ? $custom : $title;
});

// ── Yoast: Open Graph description ───────────────────────────

add_filter('wpseo_opengraph_desc', function ($desc): string {
    $desc = (string) $desc;
    $vp = bsi_seo_detect_virtual_page();
    $custom = bsi_seo_virtual_description($vp);
    if ($custom !== '') {
        return $custom;
    }

    if ($desc === '') {
        $desc = bsi_seo_fallback_description();
    }

    // Yoast подставляет сюда весь текст записи: у страниц стран это
    // 800–1500 знаков, и соцсети обрезают превью на середине фразы.
    if (mb_strlen($desc) > 300) {
        $desc = bsi_seo_trim_description($desc);
    }

    return $desc;
});

// ── Yoast: хлебные крошки виртуальных разделов ──────────────
// Yoast видит контекст самой страны, поэтому цепочка обрывалась на
// «Сингапур» — раздел («Событийные туры») не попадал ни в видимые
// крошки, ни в BreadcrumbList. Последний элемент страны становится
// ссылкой, раздел добавляется хвостом.

add_filter('wpseo_breadcrumb_links', function ($links) {
    if (!is_array($links) || empty($links)) {
        return $links;
    }

    $vp = bsi_seo_detect_virtual_page();
    if (!$vp || !$vp['country']) {
        return $links;
    }

    $last = end($links);
    reset($links);

    // Раздел уже добавлен (например, фильтром для новостей в country.php).
    if (is_array($last) && isset($last['text']) && $last['text'] === $vp['label']) {
        return $links;
    }

    $last_key = array_key_last($links);
    if (is_array($links[$last_key]) && empty($links[$last_key]['url'])) {
        $links[$last_key]['url'] = get_permalink($vp['country']->ID);
    }

    /* Ключ url обязателен: Yoast считает крошку без него «сломанной» и
       выбрасывает из графа весь BreadcrumbList (Schema\Breadcrumb::is_broken).
       У последней крошки он всё равно удаляется по спецификации Google. */
    $links[] = ['url' => bsi_seo_virtual_canonical($vp), 'text' => $vp['label']];

    return $links;
}, 20);

/**
 * CollectionPage и BreadcrumbList для каталога туров страны.
 *
 * Маршрут /country/{slug}/tours/ не задаёт запись (inc/post-types/tour.php),
 * для WordPress это лента блога. Yoast такую страницу не опознаёт и обоих
 * узлов не выводит — собираем сами, крошки те же, что видны на странице.
 */
function bsi_seo_country_tours_graph(array $graph, array $vp): array
{
    foreach ($graph as $piece) {
        $types = (array) ($piece['@type'] ?? []);
        if (array_intersect($types, ['WebPage', 'CollectionPage', 'BreadcrumbList'])) {
            return $graph;
        }
    }

    $url = bsi_seo_virtual_canonical($vp);
    $crumbs = [
        ['Главная', home_url('/')],
        ['Страны', (string) get_post_type_archive_link('country')],
        [$vp['country']->post_title, (string) get_permalink($vp['country']->ID)],
        [$vp['label'], ''],
    ];

    $items = [];
    foreach ($crumbs as $index => [$name, $link]) {
        $item = ['@type' => 'ListItem', 'position' => $index + 1, 'name' => $name];
        // Последняя крошка — текущая страница, ссылка ей не нужна.
        if ($link !== '') {
            $item['item'] = $link;
        }
        $items[] = $item;
    }

    $site_suffix = ' | ' . get_bloginfo('name');
    $graph[] = [
        '@type'       => 'CollectionPage',
        '@id'         => $url,
        'url'         => $url,
        'name'        => str_replace($site_suffix, '', bsi_seo_virtual_title($vp)),
        'description' => bsi_seo_virtual_description($vp),
        'isPartOf'    => ['@id' => home_url('/#website')],
        'breadcrumb'  => ['@id' => $url . '#breadcrumb'],
        'inLanguage'  => get_bloginfo('language'),
    ];
    $graph[] = [
        '@type'           => 'BreadcrumbList',
        '@id'             => $url . '#breadcrumb',
        'itemListElement' => $items,
    ];

    return $graph;
}

// ── Yoast: schema-граф виртуальных разделов ─────────────────
// Yoast строит граф по запрошенной записи — странице страны. В итоге
// на /country/singapur/sobytiynye-tury/ WebPage@id, url, name и
// description описывали /country/singapur/ («Сингапур — отдых и туры»),
// то есть страница объявляла себя дублем родителя.

add_filter('wpseo_schema_graph', function (array $graph): array {
    $vp = bsi_seo_detect_virtual_page();
    if (!$vp || !$vp['country']) {
        return $graph;
    }

    if ($vp['qv'] === 'country_tours') {
        return bsi_seo_country_tours_graph($graph, $vp);
    }

    $new_url = bsi_seo_virtual_canonical($vp);
    $old_url = trailingslashit((string) get_permalink($vp['country']->ID));
    if ($new_url === '' || $old_url === '' || $new_url === $old_url) {
        return $graph;
    }

    /* Идентификаторы узлов (@id и ссылки на них из breadcrumb, isPartOf,
       primaryImageOfPage) строятся от URL страны — переносим на URL раздела.
       Правим только ключи @id: обычные URL (item у крошек) ведут на страну
       по делу, и подменять их нельзя. */
    $rebase = function ($node) use (&$rebase, $old_url, $new_url) {
        if (!is_array($node)) {
            return $node;
        }

        foreach ($node as $key => $value) {
            if (is_array($value)) {
                $node[$key] = $rebase($value);
                continue;
            }
            if ($key === '@id' && is_string($value) && strpos($value, $old_url) === 0) {
                $node[$key] = $new_url . substr($value, strlen($old_url));
            }
        }

        return $node;
    };

    $graph = $rebase($graph);

    $title = bsi_seo_virtual_title($vp);
    $name = $title !== '' ? preg_replace('/\s*\|\s*' . preg_quote(get_bloginfo('name'), '/') . '$/u', '', $title) : '';
    $desc = bsi_seo_virtual_description($vp);

    foreach ($graph as &$piece) {
        $types = isset($piece['@type']) ? (array) $piece['@type'] : [];
        if (!in_array('WebPage', $types, true) && !in_array('CollectionPage', $types, true)) {
            continue;
        }

        $piece['url'] = $new_url;
        if ($name !== '') {
            $piece['name'] = $name;
        }
        if ($desc !== '') {
            $piece['description'] = $desc;
        }

        /* Каталоги — это списки записей, а не текстовые страницы. */
        $catalogs = ['country_tours', 'country_hotels', 'country_promos', 'country_events', 'country_excursions', 'country_education', 'country_news', 'country_resorts'];
        if (in_array($vp['qv'], $catalogs, true)) {
            $piece['@type'] = 'CollectionPage';
        }

        /* Даты правки страны к разделу отношения не имеют. */
        unset($piece['datePublished'], $piece['dateModified']);
    }
    unset($piece);

    return $graph;
});

// ── WordPress core fallback (если Yoast деактивирован) ──────

add_filter('document_title_parts', function (array $parts): array {
    if (defined('WPSEO_VERSION')) {
        return $parts;
    }

    $vp = bsi_seo_detect_virtual_page();
    if (!$vp || !$vp['country']) {
        return $parts;
    }

    $parts['title'] = $vp['country']->post_title . ' — ' . $vp['label'];

    return $parts;
});

add_action('wp_head', function (): void {
    if (defined('WPSEO_VERSION')) {
        return;
    }

    $vp = bsi_seo_detect_virtual_page();
    $desc = bsi_seo_virtual_description($vp);
    if ($desc === '') {
        $desc = bsi_seo_fallback_description();
    }
    if ($desc !== '') {
        printf(
            '<meta name="description" content="%s">' . "\n",
            esc_attr($desc)
        );
    }

    $canonical = bsi_seo_virtual_canonical($vp);
    if ($canonical !== '') {
        printf(
            '<link rel="canonical" href="%s">' . "\n",
            esc_url($canonical)
        );
        return;
    }

    if (empty($_SERVER['QUERY_STRING'])) {
        return;
    }

    $clean = strtok(home_url(add_query_arg([])), '?');
    if ($clean !== false) {
        printf(
            '<link rel="canonical" href="%s">' . "\n",
            esc_url(trailingslashit($clean))
        );
    }
}, 1);

// ── 301: редиректы со старых URL с числовыми ID ─────────────
// Миграция: старый сайт использовал /country/{slug}/tours/{ID}/
// и аналогичные паттерны. Ловим 404 → ищем пост по ID → 301.

add_action('template_redirect', function () {
    if (!is_404()) {
        return;
    }

    $request_uri = $_SERVER['REQUEST_URI'] ?? '';
    $path = trim((string) parse_url($request_uri, PHP_URL_PATH), '/');

    if (!preg_match('#/(\d+)/?$#', $path, $m)) {
        return;
    }

    // Карточка отеля из хаба: число в адресе — идентификатор хаба, а не пост
    // WordPress. Совпадение с чужим ID уводило на случайную запись, поэтому
    // такие адреса отдаём странице отеля (inc/hotels-api/hotel-page.php).
    if (preg_match('#(^|/)country/[^/]+/hotel/\d+$#', $path)) {
        return;
    }

    $post_id = (int) $m[1];
    if ($post_id < 1 || $post_id > 9999999) {
        return;
    }

    $post = get_post($post_id);
    if (!$post || $post->post_status !== 'publish') {
        return;
    }

    $public_types = get_post_types(['public' => true]);
    if (!isset($public_types[$post->post_type])) {
        return;
    }

    $canonical = get_permalink($post->ID);
    if (!$canonical) {
        return;
    }

    wp_redirect($canonical, 301);
    exit;
}, 1);

// ── robots.txt: блокировка фильтров и служебных URL ─────────
// Приоритет PHP_INT_MAX — после Yoast (99999). Yoast вырезает из вывода
// дефолтный блок WordPress (User-agent + wp-admin) и дописывает свой,
// из-за чего файл начинался с Disallow без User-agent и содержал
// второй Sitemap. Отдаём файл целиком последними.

add_filter('robots_txt', function ($output, $public) {
    if (!$public) {
        return $output;
    }

    // Параметры фильтрации и сортировки каталогов. Пагинация
    // (page/paged) сюда НЕ входит: её закрытие мешает обходу
    // каталогов, от дублей там защищает canonical.
    $filter_params = [
        'sort', 'orderby', 'order',
        'region', 'resort', 'tour_type', 'program', 'accommodation',
        'age', 'age_min', 'age_max',
        'duration', 'duration_min', 'duration_max',
        'date_from', 'date_to', 'group_arrival',
        'archive', 'kind', 'direction',
        'country', 'type', 'language',
    ];

    $common = [
        'Disallow: /wp-admin/',
        'Allow: /wp-admin/admin-ajax.php',
        'Disallow: /wp-includes/',
        'Disallow: /wp-json/',
        'Disallow: /*?s=',
    ];

    $lines = ['User-agent: *'];
    $lines = array_merge($lines, $common);
    $lines[] = '';
    $lines[] = '# Фильтры и сортировка — дубли контента';
    foreach ($filter_params as $param) {
        $lines[] = 'Disallow: /*?' . $param . '=';
    }

    // Яндекс: Clean-param склеивает URL с параметрами и без,
    // не исключая страницы из обхода — точнее, чем Disallow.
    $lines[] = '';
    $lines[] = 'User-agent: Yandex';
    $lines = array_merge($lines, $common);
    foreach (array_chunk($filter_params, 12) as $chunk) {
        $lines[] = 'Clean-param: ' . implode('&', $chunk);
    }

    $lines[] = '';
    $lines[] = 'Sitemap: ' . home_url('/sitemap_index.xml');

    return implode("\n", $lines) . "\n";
}, PHP_INT_MAX, 2);

// ── Sitemap: виртуальные подстраницы стран ───────────────────

add_filter('wpseo_sitemap_index', function ($index) {
    $index .= '  <sitemap>' . "\n";
    $index .= '    <loc>' . esc_url(home_url('/country-sections-sitemap.xml')) . '</loc>' . "\n";
    $index .= '    <lastmod>' . gmdate('c') . '</lastmod>' . "\n";
    $index .= '  </sitemap>' . "\n";

    return $index;
});

add_action('init', function () {
    if (!class_exists('WPSEO_Sitemaps')) {
        return;
    }

    global $wpseo_sitemaps;
    if (!isset($wpseo_sitemaps) || !method_exists($wpseo_sitemaps, 'register_sitemap')) {
        return;
    }

    $wpseo_sitemaps->register_sitemap('country-sections', 'bsi_sitemap_country_sections');
});

/**
 * Отсеивает записи country, которые на самом деле являются регионами.
 *
 * Для каждого региона создаётся парный пост country, но его постоянная
 * ссылка выглядит как /country/{страна}/{регион}/. Разделы вида
 * /country/{регион}/tours/ у таких записей отдают 404.
 */
function bsi_seo_country_is_top_level(WP_Post $country): bool
{
    $expected = trailingslashit(home_url('/country/' . $country->post_name));
    $actual = (string) get_permalink($country->ID);

    return trailingslashit($actual) === $expected;
}

/**
 * Проверяет, есть ли у страны контент конкретного раздела.
 *
 * Разделы «Виза», «Памятка» и «Правила въезда» отдают 404, когда
 * связанной записи нет. «Событийные туры» отдают 200 всегда, поэтому
 * без проверки в sitemap попали бы 59 пустых каталогов. «Депозиты в
 * отелях» отдают 404 без записи, но проверяем и здесь — чтобы страны
 * без депозитов не попадали в sitemap ссылками на 404.
 * «Туры» и «Отели» тоже отдают 200 всегда: пустые закрываем от индекса
 * и убираем из sitemap (фильтр wpseo_robots_array ниже).
 */
function bsi_seo_country_section_exists(int $country_id, string $qv): bool
{
    // Страница трансферов есть только в режиме «Страница на сайте».
    if ($qv === 'country_transfers') {
        return function_exists('bsi_country_transfers_mode')
            && bsi_country_transfers_mode($country_id) === 'page';
    }

    if ($qv === 'country_tours') {
        return bsi_seo_country_has_tours($country_id);
    }

    if ($qv === 'country_hotels') {
        return bsi_seo_country_has_hotels($country_id);
    }

    $linked = [
        'country_visa'        => ['visa', 'visa_country'],
        'country_memo'        => ['tourist_memo', 'memo_country'],
        'country_entry_rules' => ['entry_rules', 'entry_rules_country'],
        'country_events'      => ['event', 'tour_country'],
        'country_deposits'    => ['hotel_deposit', 'hotel_deposit_country'],
        'country_excursions'  => ['excursion', 'excursion_country'],
    ];

    if (!isset($linked[$qv])) {
        return true;
    }

    [$post_type, $meta_key] = $linked[$qv];

    // tour_country хранит корневую страну ветки — поднимаемся к корню.
    if ($qv === 'country_events') {
        $parent = wp_get_post_parent_id($country_id);
        while ($parent) {
            $country_id = (int) $parent;
            $parent = wp_get_post_parent_id($country_id);
        }
    }

    $found = get_posts([
        'post_type'        => $post_type,
        'post_status'      => 'publish',
        'posts_per_page'   => 1,
        'fields'           => 'ids',
        'no_found_rows'    => true,
        'suppress_filters' => false,
        'meta_query'       => [
            [
                'key'     => $meta_key,
                'value'   => $country_id,
                'compare' => '=',
            ],
        ],
    ]);

    return !empty($found);
}

/**
 * Есть ли у страны туры, которые сейчас показывает каталог.
 * Те же ID и срок показа, что в country-tours.php.
 */
function bsi_seo_country_has_tours(int $country_id): bool
{
    if (!function_exists('bsi_get_country_tour_candidate_ids_cached')) {
        return true;
    }

    $ids = bsi_get_country_tour_candidate_ids_cached($country_id);
    if (function_exists('bsi_schedule_filter_post__in_ids')) {
        $ids = bsi_schedule_filter_post__in_ids($ids);
    }

    return !empty($ids);
}

/**
 * Есть ли у страны каталог отелей: из хаба или из записей WordPress.
 * Источник выбирается так же, как в country-hotels.php.
 */
function bsi_seo_country_has_hotels(int $country_id): bool
{
    if (function_exists('bsi_hotels_api') && bsi_hotels_api() !== null) {
        // Хаб недоступен и списка стран нет — не знаем, пуст ли каталог.
        // Раздел не закрываем, чтобы сбой хаба не выкинул его из индекса.
        if (bsi_hotels_api_published_countries() === null
            || bsi_hotels_api_enabled_for_country($country_id)
        ) {
            return true;
        }
    }

    $found = get_posts([
        'post_type'        => 'hotel',
        'post_status'      => 'publish',
        'posts_per_page'   => 1,
        'fields'           => 'ids',
        'no_found_rows'    => true,
        'suppress_filters' => false,
        'meta_query'       => [
            [
                'key'     => 'hotel_country',
                'value'   => $country_id,
                'compare' => '=',
            ],
        ],
    ]);

    return !empty($found);
}

function bsi_sitemap_country_sections() {
    $sections = bsi_seo_virtual_sections();

    $countries = get_posts([
        'post_type'      => 'country',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'title',
        'order'          => 'ASC',
    ]);

    if (empty($countries)) {
        return;
    }

    $xml = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

    foreach ($countries as $country) {
        if (!bsi_seo_country_is_top_level($country)) {
            continue;
        }

        foreach ($sections as $qv => $info) {
            if (!bsi_seo_country_section_exists((int) $country->ID, $qv)) {
                continue;
            }

            $url = trailingslashit(
                home_url('/country/' . $country->post_name . '/' . $info['slug'])
            );
            $mod = get_the_modified_date('c', $country);

            $xml .= '  <url>' . "\n";
            $xml .= '    <loc>' . esc_url($url) . '</loc>' . "\n";
            $xml .= '    <lastmod>' . $mod . '</lastmod>' . "\n";
            $xml .= '    <changefreq>weekly</changefreq>' . "\n";
            $xml .= '    <priority>0.6</priority>' . "\n";
            $xml .= '  </url>' . "\n";
        }
    }

    $xml .= bsi_sitemap_resort_sections_urls();

    $xml .= '</urlset>';

    global $wpseo_sitemaps;
    if (isset($wpseo_sitemaps)) {
        $wpseo_sitemaps->set_sitemap($xml);
    }
}

/**
 * URL разделов курортов — /country/{c}/{region}/{resort}/{section}/.
 *
 * Сами курорты Yoast отдаёт в sitemap таксономий, а разделы — виртуальные
 * страницы, о которых он не знает. Отдаём только те, что реально
 * открываются: раздел ниже порога записей возвращает 404.
 */
function bsi_sitemap_resort_sections_urls(): string
{
    if (!function_exists('bsi_resort_sections')) {
        return '';
    }

    $terms = get_terms([
        'taxonomy' => 'resort',
        'hide_empty' => false,
        'fields' => 'ids',
    ]);

    if (is_wp_error($terms) || empty($terms)) {
        return '';
    }

    $thin = bsi_resort_thin_term_ids();
    $xml = '';

    foreach ($terms as $term_id) {
        $term_id = (int) $term_id;

        // Пустой курорт закрыт от индекса — его разделы тем более
        if (in_array($term_id, $thin, true)) {
            continue;
        }

        foreach (array_keys(bsi_resort_sections()) as $section) {
            $url = bsi_resort_section_url($term_id, $section);
            if ($url === '') {
                continue;
            }

            $xml .= '  <url>' . "\n";
            $xml .= '    <loc>' . esc_url($url) . '</loc>' . "\n";
            $xml .= '    <changefreq>weekly</changefreq>' . "\n";
            $xml .= '    <priority>0.6</priority>' . "\n";
            $xml .= '  </url>' . "\n";
        }
    }

    return $xml;
}


// ── oEmbed: убираем служебные URL из обхода ─────────────────
// WordPress добавляет в <head> ссылки вида
// /wp-json/oembed/1.0/embed?url=... — поисковики идут по ним и
// тянут в индекс JSON/XML-ответы. Тема эти ссылки не использует.

add_action('init', function (): void {
    remove_action('wp_head', 'wp_oembed_add_discovery_links');
    remove_action('wp_head', 'wp_oembed_add_host_js');
});

// Ответы REST API не должны индексироваться, даже если робот
// дошёл до них по внешней ссылке.

add_filter('rest_post_dispatch', function ($response) {
    if ($response instanceof WP_REST_Response) {
        $response->header('X-Robots-Tag', 'noindex, follow');
    }

    return $response;
}, 10, 1);

// ── Служебные таксономии и CPT: вне sitemap и вне индекса ────
// Архивы фильтрующих таксономий («Гид», «Английский», «Отель»,
// регионы, курорты) дублируют нормальные страницы каталога:
// /?region=parizh повторяет /country/francziya/ile-de-france/parizh/.
// Регистрацию не трогаем — меняется только SEO-слой.

function bsi_seo_excluded_taxonomies(): array
{
    return [
        'region',
        /* `resort` убран из списка: у курорта своя страница-гид
           (taxonomy-resort.php). Наполненные курорты индексируются,
           пустые закрываются точечно — см. bsi_resort_is_indexable(). */
        'tour_include',
        'excursion_type',
        'excursion_format',
        'excursion_transport',
        'excursion_include',
        'excursion_language',
        'education_language',
        'education_program',
        'education_meal_type',
        'education_accommodation_type',
        'visa_type',
        'insurance_type',
        'amenity',
        'meal_plan',
        'agency_event_kind',
        'agency_event_direction',
        'agency_item_type',
        'event_tour_type',
        /* Архивы этих двух живут только по служебному адресу (`/?tour_type=`,
           `/?sight_type=`), который сам же robots.txt и запрещает. Они нужны
           как фильтры каталога, отдельными страницами не работают. */
        'tour_type',
        'sight_type',
        'promo_type',
        'news_type',
        'offer_badge',
    ];
}

/**
 * CPT без самостоятельной посадочной ценности: карточки партнёров,
 * подборки для главной, памятки и правила въезда (выводятся внутри
 * разделов страны).
 */
function bsi_seo_excluded_post_types(): array
{
    return [
        'partner',
        'offer_collection',
        'tourist_memo',
        'entry_rules',
    ];
}

/** Шаблоны служебных страниц: noindex + вне sitemap. */
function bsi_seo_noindex_page_templates(): array
{
    return [
        'page-check-claim.php',
    ];
}

add_filter('wpseo_exclude_from_sitemap_by_post_ids', function ($ids) {
    $ids = is_array($ids) ? $ids : [];

    $pages = get_posts([
        'post_type' => 'page',
        'post_status' => 'any',
        'fields' => 'ids',
        'posts_per_page' => -1,
        'meta_query' => [[
            'key' => '_wp_page_template',
            'value' => bsi_seo_noindex_page_templates(),
            'compare' => 'IN',
        ]],
    ]);

    return array_values(array_unique(array_merge($ids, array_map('intval', $pages))));
});

add_filter('wpseo_sitemap_exclude_taxonomy', function ($exclude, $taxonomy) {
    if (in_array($taxonomy, bsi_seo_excluded_taxonomies(), true)) {
        return true;
    }

    return $exclude;
}, 10, 2);

add_filter('wpseo_sitemap_exclude_post_type', function ($exclude, $post_type) {
    if (in_array($post_type, bsi_seo_excluded_post_types(), true)) {
        return true;
    }

    return $exclude;
}, 10, 2);

// Те же страницы закрываем от индексации: sitemap их больше не
// отдаёт, но робот может прийти по внутренней ссылке.

add_filter('wpseo_robots_array', function ($robots) {
    $noindex = false;

    if (is_page_template(bsi_seo_noindex_page_templates())) {
        // Служебные страницы для менеджеров (проверка заявки) — не для поиска.
        $noindex = true;
    } elseif (is_author() || is_date()) {
        $noindex = true;
    } elseif (is_tax(bsi_seo_excluded_taxonomies())) {
        $noindex = true;
    } elseif (is_tax('resort')) {
        // Курорт без описания и почти без карточек — тонкая страница
        $noindex = !bsi_resort_is_indexable((int) get_queried_object_id());
    } elseif (is_singular(bsi_seo_excluded_post_types())
        || is_post_type_archive(bsi_seo_excluded_post_types())
    ) {
        $noindex = true;
    } else {
        // Пустой каталог туров или отелей страны. Наполнят — откроется сам.
        $vp = bsi_seo_detect_virtual_page();
        if ($vp && $vp['country']
            && in_array($vp['qv'], ['country_tours', 'country_hotels'], true)
        ) {
            $noindex = !bsi_seo_country_section_exists((int) $vp['country']->ID, $vp['qv']);
        }
    }

    if ($noindex && is_array($robots)) {
        $robots['index'] = 'noindex';
    }

    return $robots;
}, 10, 1);

// ── llms.txt: описание сайта для ИИ-поиска ──────────────────
// Корень сайта не деплоится (выкатывается только папка темы),
// поэтому файл отдаём хуком, как и верификацию Яндекса.

add_action('init', function (): void {
    if (bsi_seo_request_path() !== 'llms.txt') {
        return;
    }

    $home = untrailingslashit(home_url());

    $lines = [
        '# BSI Group',
        '',
        '> Туроператор полного цикла, работает с 1990 года. Туры по всему миру,',
        '> подбор отелей, образование за рубежом, визовая поддержка,',
        '> страхование и деловой туризм. Работает с туристами и турагентствами.',
        '',
        '## Основные разделы',
        '',
        '- [Туры](' . $home . '/tury/): подбор и бронирование туров по направлениям',
        '- [Страны](' . $home . '/country/): по каждой стране — туры, отели, курорты, визы, правила въезда',
        '- [Отели](' . $home . '/hotels/): каталог отелей с описаниями и рейтингами',
        '- [Образование за рубежом](' . $home . '/obrazovanie-za-rubezhom/): языковые школы, детские лагеря, программы для взрослых',
        '- [Событийные туры](' . $home . '/sobytiynye-tury/): поездки на концерты, спортивные и культурные события',
        '- [Визы](' . $home . '/vizy/): оформление виз, документы и сроки по странам',
        '- [Страхование](' . $home . '/strahovanie/): полисы для путешественников',
        '- [Деловой туризм](' . $home . '/business/): MICE, корпоративные и бизнес-поездки',
        '',
        '## Турагентствам',
        '',
        '- [Раздел для агентств](' . $home . '/turagenstvam/): договор, документы, условия сотрудничества',
        '- [Бонусная программа](' . $home . '/bonusnaya-programma/): комиссия и порядок выплат',
        '- [Где купить](' . $home . '/gde-kupit/): офисы и агентства-партнёры',
        '',
        '## Компания',
        '',
        '- [О компании](' . $home . '/o-kompanii/)',
        '- [Контакты](' . $home . '/kontakty/): адреса офисов, телефоны, режим работы',
        '- [Новости](' . $home . '/novosti/)',
        '',
        '## Дополнительно',
        '',
        '- [Карта сайта](' . $home . '/sitemap_index.xml)',
    ];

    header('Content-Type: text/plain; charset=UTF-8');
    echo implode("\n", $lines) . "\n";
    exit;
});

// ── 301: старые URL стран с ISO-кодами ──────────────────────
// На прежнем сайте страны жили по трёхбуквенным кодам
// (/country/fra/, /country/irl/visa), сейчас — по транслитерации
// (/country/francziya/). Яндекс до сих пор держит старые адреса в
// выдаче: /country/irl/visa входит в топ-50 по 52 запросам, а сайт
// отвечает 404. Переводим такие адреса на актуальные разделы.

function bsi_seo_legacy_country_codes(): array
{
    return [
        'alb' => 'albaniya',
        'arm' => 'armeniya',
        'aut' => 'avstriya',
        'aze' => 'azerbajdzhan',
        'bhr' => 'bahrejn',
        'bel' => 'belgiya',
        'blr' => 'belorussiya',
        'brn' => 'brunej',
        'btn' => 'butan',
        'cze' => 'chehiya',
        'mne' => 'chernogoriya',
        'phl' => 'filippiny',
        'fra' => 'francziya',
        'deu' => 'germaniya',
        'grc' => 'grecziya',
        'geo' => 'gruziya',
        'hrv' => 'hovatiya',
        'ind' => 'indiya',
        'idn' => 'indoneziya',
        'irl' => 'irlandiya',
        'esp' => 'ispaniya',
        'ita' => 'italiya',
        'khm' => 'kambodzha',
        'qat' => 'katar',
        'kaz' => 'kazahstan',
        'cyp' => 'kipr',
        'chn' => 'kitaj',
        'kgz' => 'kyrgyzstan',
        'lao' => 'laos',
        'lux' => 'lyuksemburg',
        'mys' => 'malajziya',
        'mdv' => 'maldivy',
        'mus' => 'mavrikij',
        'mmr' => 'myanma',
        'npl' => 'nepal',
        'nld' => 'niderlandy',
        'are' => 'oae',
        'omn' => 'oman',
        'pak' => 'pakistan',
        'prt' => 'portugaliya',
        'rus' => 'rossiya',
        'sau' => 'saudovskaya-araviya',
        'syc' => 'sejshely',
        'srb' => 'serbia',
        'lka' => 'shri-lanka',
        'che' => 'shvejczariya',
        'sgp' => 'singapur',
        'svk' => 'slovakiya',
        'svn' => 'sloveniya',
        'usa' => 'ssha',
        'tha' => 'tailand',
        'tur' => 'turcziya',
        'tkm' => 'turkmenistan',
        'uzb' => 'uzbekistan',
        'gbr' => 'velikobritaniya',
        'hun' => 'vengriya',
        'vnm' => 'vetnam',
        'jpn' => 'yaponiya',
        'kor' => 'yuzhnaya-koreya',
    ];
}

/**
 * Сопоставляет тип тура из старого URL `/country/{iso}/tip-tura/{type}/`
 * с подстраницей страны.
 *
 * На старом сайте типов тура под две сотни (пляжный отдых, горнолыжные,
 * шопинг-туры и так далее), отдельных разделов под них нет — такие URL уходят
 * в общий каталог туров. Здесь перечислены только те типы, которым на новом
 * сайте есть точное соответствие: без этого запросы вида «экскурсионные туры
 * в италию» приземлялись на каталог туров и теряли тематику.
 */
function bsi_seo_legacy_tour_type_target(string $base, array $parts, int $country_id): string
{
    $type = strtolower($parts[3] ?? '');

    $map = [
        'ekskursionnye-tury'              => 'country_excursions',
        'excursion'                       => 'country_excursions',
        'excursions-and-rest'             => 'country_excursions',
        'excursion-tours-with-flight'     => 'country_excursions',
        'excursion-tours-without-flight'  => 'country_excursions',
        'event-tours'                     => 'country_events',
    ];

    if (!isset($map[$type])) {
        return $base . 'tours/';
    }

    $qv = $map[$type];

    // Раздела у страны может не быть — тогда общий каталог туров, а не 404.
    if (!bsi_seo_country_section_exists($country_id, $qv)) {
        return $base . 'tours/';
    }

    $sections = bsi_seo_virtual_sections();

    return $base . $sections[$qv]['slug'] . '/';
}

/**
 * Сопоставляет раздел старого URL с разделом нового.
 * Неизвестный раздел ведёт на страницу страны.
 */
function bsi_seo_legacy_country_target(string $base, array $parts, int $country_id): string
{
    $section = strtolower($parts[2] ?? '');

    switch ($section) {
        case 'tip-tura':
            return bsi_seo_legacy_tour_type_target($base, $parts, $country_id);

        case 'visa':
            return bsi_seo_country_section_exists($country_id, 'country_visa')
                ? $base . 'visa/'
                : $base;

        case 'tours':
            return $base . 'tours/';

        case 'hotels':
        case 'cities':
            return $base . 'hotel/';

        case 'kurorty':
        case 'resorts':
            return $base . 'kurorty/';

        case 'news':
        case 'novosti':
            return $base . 'novosti/';

        case 'promo':
        case 'akcii':
            return $base . 'promo/';

        case 'ekskursii':
        case 'excursions':
            return $base . 'ekskursii/';

        case 'obuchenie':
        case 'education':
            return $base . 'obuchenie/';

        default:
            return $base;
    }
}

add_action('template_redirect', function () {
    if (!is_404()) {
        return;
    }

    $path = bsi_seo_request_path();
    if ($path === '') {
        return;
    }

    $parts = explode('/', $path);

    // Страховая страница старого сайта — единственный /static/ в выдаче.
    if ($parts[0] === 'static' && ($parts[1] ?? '') === 'med_alfa') {
        wp_redirect(home_url('/strahovanie/'), 301);
        exit;
    }

    if ($parts[0] !== 'country' || count($parts) < 2) {
        return;
    }

    $codes = bsi_seo_legacy_country_codes();
    $code = strtolower($parts[1]);
    if (!isset($codes[$code])) {
        return;
    }

    $country = get_page_by_path($codes[$code], OBJECT, 'country');
    if (!$country instanceof WP_Post || $country->post_status !== 'publish') {
        return;
    }

    $base = trailingslashit(home_url('/country/' . $country->post_name));

    wp_redirect(bsi_seo_legacy_country_target($base, $parts, (int) $country->ID), 301);
    exit;
}, 1);

// ── 301: разделы страны, зарегистрированные дважды ──────────
// «Памятка» и «Правила въезда» получили по второму адресу: разделы
// завели повторно с другим slug, старое правило осталось. Обе пары
// открывали один шаблон, то есть каждая страна отдавала два одинаковых
// URL. Дублирующие правила удалены; здесь уводим уже известные
// поисковику адреса на основные. Приоритет 0 — раньше роутеров разделов.

add_action('template_redirect', function () {
    $path = bsi_seo_request_path();
    if ($path === '') {
        return;
    }

    $aliases = [
        'memo' => 'pamyatka',
        'entry-rules' => 'pravila-vyezda',
    ];

    if (!preg_match('#^country/([^/]+)/([^/]+)/?$#', $path, $m)) {
        return;
    }

    if (!isset($aliases[$m[2]])) {
        return;
    }

    wp_redirect(
        trailingslashit(home_url('/country/' . $m[1] . '/' . $aliases[$m[2]])),
        301
    );
    exit;
}, 0);

// ── Заголовки архивов CPT ───────────────────────────────────
// Стандартный archive.php выводит the_archive_title(), который для
// /hotels/ давал «Архивы: Отели» — служебная формулировка WordPress
// попадала и в H1, и в <title>.

add_filter('get_the_archive_title_prefix', '__return_empty_string');

/**
 * Заголовок H1 на странице архива (ключ — post_type).
 * Короткий: рядом уже есть контекст страницы.
 */
function bsi_seo_archive_titles(): array
{
    return [
        'hotel'         => 'Каталог отелей',
        'education'     => 'Образование за рубежом',
        'documentation' => 'Материалы для турагентств',
        'news'          => 'Новости',
        'promo'         => 'Акции и спецпредложения',
        'excursion'     => 'Экскурсии',
        'tour'          => 'Туры',
        'country'       => 'Страны и направления',
        'insurance'     => 'Страхование путешественников',
        'visa'          => 'Оформление виз',
        'agency_event'  => 'Мероприятия для турагентств',
        'project'       => 'Проекты',
    ];
}

/**
 * Заголовок для <title> архива — длиннее H1.
 *
 * В выдаче у пользователя нет контекста страницы, поэтому «Каталог
 * отелей» (21 символ вместе с именем сайта) не отвечает ни на один
 * запрос. Норма — 60-70 символов.
 */
function bsi_seo_archive_seo_titles(): array
{
    return [
        'hotel'         => 'Отели по всему миру — каталог с фото, рейтингами и ценами',
        'education'     => 'Образование за рубежом — языковые школы, лагеря и программы',
        'documentation' => 'Турагентствам — документы, обучение и условия работы',
        'news'          => 'Новости туризма — направления, спецпредложения и события',
        'promo'         => 'Акции и спецпредложения на туры — скидки и раннее бронирование',
        'excursion'     => 'Экскурсии — программы, расписание и цены',
        'tour'          => 'Туры по всему миру — подбор, цены и бронирование',
        'country'       => 'Страны и направления — туры, отели, курорты и визы',
        'insurance'     => 'Страхование путешественников — полисы и условия',
        'visa'          => 'Оформление виз — документы, сроки и стоимость по странам',
        'agency_event'  => 'Мероприятия для турагентств — вебинары и рекламные туры',
        'project'       => 'Проекты BSI Group',
    ];
}

add_filter('get_the_archive_title', function ($title) {
    if (!is_post_type_archive()) {
        return $title;
    }

    $queried_type = get_query_var('post_type');
    if (is_array($queried_type)) {
        $queried_type = reset($queried_type);
    }

    $map = bsi_seo_archive_titles();

    return $map[(string) $queried_type] ?? $title;
}, 20);

// Тот же заголовок — в <title> выдачи, если он не задан в Yoast вручную.

add_filter('wpseo_title', function ($title) {
    if (!is_post_type_archive()) {
        return $title;
    }

    $queried_type = get_query_var('post_type');
    if (is_array($queried_type)) {
        $queried_type = reset($queried_type);
    }

    $map = bsi_seo_archive_seo_titles();
    $custom = $map[(string) $queried_type] ?? '';

    // Заменяем только служебную заготовку («Архив …»), не трогая
    // заголовок, заданный в настройках Yoast вручную.
    if ($custom === '' || mb_stripos((string) $title, 'Архив') !== 0) {
        return $title;
    }

    return $custom . ' | ' . get_bloginfo('name');
}, 20);

// ── og:image для страниц без своей картинки ─────────────────
// Главная, страны и каталоги отдавались без og:image: ссылка в
// Telegram, ВК или WhatsApp выглядела голым текстом. Yoast выводит тег
// только когда изображение у страницы есть, поэтому подставляем своё.

/**
 * Подбирает изображение для соцсетей под текущий контекст.
 */
function bsi_seo_social_image_url(): string
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $cached = '';

    // Главная — первый баннер из ACF-подборки.
    if (is_front_page()) {
        $front_id = (int) get_option('page_on_front');
        $banners = ($front_id && function_exists('get_field')) ? get_field('banners', $front_id) : [];
        if (is_array($banners)) {
            foreach ($banners as $banner) {
                /* Поле отдаёт ID вложения (custom-fields/pages/main-banners.php). */
                $banner_url = wp_get_attachment_image_url((int) ($banner['img'] ?? 0), 'full');
                $cached = bsi_seo_social_image_accept((string) ($banner_url ?: ''));
                if ($cached !== '') {
                    return $cached;
                }
            }
        }
    }

    // Запись — миниатюра, галерея страны, затем картинка из контента.
    if (is_singular()) {
        $post_id = (int) get_queried_object_id();

        if ($post_id && has_post_thumbnail($post_id)) {
            $cached = bsi_seo_social_image_accept((string) get_the_post_thumbnail_url($post_id, 'large'));
            if ($cached !== '') {
                return $cached;
            }
        }

        if (is_singular('country') && function_exists('get_field')) {
            $gallery = get_field('galereya', $post_id);
            if (is_array($gallery)) {
                foreach ($gallery as $item) {
                    $url = is_array($item) ? ($item['url'] ?? '') : (string) $item;
                    $cached = bsi_seo_social_image_accept((string) $url);
                    if ($cached !== '') {
                        return $cached;
                    }
                }
            }
        }

        $content = (string) get_post_field('post_content', $post_id);
        if ($content !== '' && preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $content, $m)) {
            $cached = bsi_seo_social_image_accept($m[1]);
            if ($cached !== '') {
                return $cached;
            }
        }

        if (is_singular('country')) {
            $cached = bsi_seo_country_preview_image($post_id);
            if ($cached !== '') {
                return $cached;
            }
        }
    }

    // Каталог на шаблоне страницы (образование) своей картинки не имеет:
    // карточки берут изображение из миниатюры или ACF-галереи записи.
    if (is_page()) {
        $uri = untrailingslashit((string) get_page_uri((int) get_queried_object_id()));
        $catalog_types = [
            'obrazovanie-za-rubezhom' => 'education',
        ];

        if (isset($catalog_types[$uri])) {
            $cached = bsi_seo_catalog_preview_image($catalog_types[$uri]);
            if ($cached !== '') {
                return $cached;
            }
        }
    }

    // Архивы и всё остальное — миниатюра свежей записи этого типа.
    if (is_post_type_archive() || is_tax() || is_category()) {
        $queried_type = get_query_var('post_type');
        if (is_array($queried_type)) {
            $queried_type = reset($queried_type);
        }

        $recent = get_posts([
            'post_type'      => $queried_type ?: 'post',
            'post_status'    => 'publish',
            'posts_per_page' => 1,
            'meta_key'       => '_thumbnail_id',
            'no_found_rows'  => true,
        ]);

        if (!empty($recent)) {
            $cached = bsi_seo_social_image_accept((string) get_the_post_thumbnail_url($recent[0]->ID, 'large'));
            if ($cached !== '') {
                return $cached;
            }
        }
    }

    // Общая растровая картинка на случай, если в контенте изображений нет.
    $cached = bsi_seo_social_image_accept(get_template_directory_uri() . '/img/og-default.jpg');

    return $cached;
}

/**
 * Обложка свежего тура или отеля страны для соцсетей.
 */
function bsi_seo_country_preview_image(int $country_id): string
{
    if ($country_id <= 0) {
        return '';
    }

    $sources = [
        [
            'post_type'  => 'tour',
            'meta_query' => function_exists('bsi_build_tour_country_meta_query') ? bsi_build_tour_country_meta_query($country_id) : [],
        ],
        [
            'post_type'  => 'hotel',
            'meta_query' => [
                [
                    'key'     => 'hotel_country',
                    'value'   => $country_id,
                    'compare' => '=',
                ],
            ],
        ],
    ];

    foreach ($sources as $source) {
        if ($source['meta_query'] === []) {
            continue;
        }

        $query_args = [
            'post_type'      => $source['post_type'],
            'post_status'    => 'publish',
            'posts_per_page' => 5,
            'fields'         => 'ids',
            'meta_key'       => '_thumbnail_id',
            'meta_query'     => $source['meta_query'],
            'no_found_rows'  => true,
        ];
        if (function_exists('bsi_query_args_append_schedule')) {
            $query_args = bsi_query_args_append_schedule($query_args);
        }

        $posts = get_posts($query_args);

        foreach ($posts as $post_id) {
            $url = bsi_seo_social_image_accept((string) get_the_post_thumbnail_url($post_id, 'large'));
            if ($url !== '') {
                return $url;
            }
        }
    }

    return '';
}

/**
 * Первая подходящая картинка из свежих записей каталога.
 * У школ миниатюра заполнена не всегда — тогда берём галерею.
 */
function bsi_seo_catalog_preview_image(string $post_type): string
{
    $posts = get_posts([
        'post_type'      => $post_type,
        'post_status'    => 'publish',
        'posts_per_page' => 5,
        'no_found_rows'  => true,
        'fields'         => 'ids',
    ]);

    foreach ($posts as $post_id) {
        $url = bsi_seo_social_image_accept((string) get_the_post_thumbnail_url($post_id, 'large'));
        if ($url !== '') {
            return $url;
        }

        if ($post_type !== 'education' || !function_exists('get_field')) {
            continue;
        }

        $gallery = get_field('education_gallery', $post_id);
        if (!is_array($gallery)) {
            continue;
        }

        foreach ($gallery as $item) {
            if (is_array($item) && !empty($item['ID'])) {
                $item_url = (string) wp_get_attachment_image_url((int) $item['ID'], 'large');
            } elseif (is_array($item)) {
                $item_url = (string) ($item['url'] ?? '');
            } elseif (is_numeric($item)) {
                $item_url = (string) wp_get_attachment_image_url((int) $item, 'large');
            } else {
                $item_url = (string) $item;
            }

            $url = bsi_seo_social_image_accept($item_url);
            if ($url !== '') {
                return $url;
            }
        }
    }

    return '';
}

/**
 * Пропускает только форматы, которые соцсети умеют показывать.
 */
function bsi_seo_social_image_accept(string $url): string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }

    $ext = strtolower((string) pathinfo((string) wp_parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));

    return in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) ? $url : '';
}

add_filter('wpseo_frontend_presentation', function ($presentation) {
    if (!is_object($presentation)) {
        return $presentation;
    }

    // Описание. Фильтр wpseo_metadesc правит то, что Yoast уже собрал, но
    // у части записей (Кипр, Пакистан) он собирает пустую строку: шаблон
    // описания для типа записи не задан, ручного значения нет. Тогда в
    // <head> печатается content="" — фильтр до этого не доходит.
    if (trim((string) ($presentation->meta_description ?? '')) === '') {
        $fallback = bsi_seo_trim_description(bsi_seo_fallback_description());
        if ($fallback !== '') {
            $presentation->meta_description = $fallback;
        }
    }

    // og:description Yoast заполняет полным текстом записи: у стран это
    // 800–1500 знаков, соцсети режут превью на середине фразы. Берём то
    // же описание, что и в <meta name="description">.
    $og_description = trim((string) ($presentation->open_graph_description ?? ''));
    $meta_description = trim((string) ($presentation->meta_description ?? ''));
    if ($meta_description !== '' && ($og_description === '' || mb_strlen($og_description) > 300)) {
        $presentation->open_graph_description = $meta_description;
    }

    if (!empty($presentation->open_graph_images)) {
        return $presentation;
    }

    $url = bsi_seo_social_image_url();
    if ($url === '') {
        return $presentation;
    }

    $presentation->open_graph_images = [
        ['url' => $url],
    ];

    if (empty($presentation->twitter_image)) {
        $presentation->twitter_image = $url;
    }

    return $presentation;
});

// ── Служебные приписки в заголовках записей ─────────────────
// Шаблон Yoast добавлял к заголовку тип записи: «… — образование за
// рубежом — BSI» (24 символа) или «… — Тур». Названия туров и программ
// и без того длинные, а в выдаче видно 60-70 символов — приписки
// вытесняли полезный текст, ничего не сообщая пользователю.

add_filter('wpseo_title', function ($title) {
    $types = ['tour', 'education', 'excursion', 'hotel', 'event', 'visa', 'insurance'];

    if (!is_singular($types)) {
        return $title;
    }

    $post_id = (int) get_queried_object_id();
    if (!$post_id) {
        return $title;
    }

    // Заголовок, вписанный в Yoast вручную, оставляем как есть.
    $manual = trim((string) get_post_meta($post_id, '_yoast_wpseo_title', true));
    if ($manual !== '') {
        return $title;
    }

    $post_title = trim(wp_strip_all_tags((string) get_the_title($post_id)));
    if ($post_title === '') {
        return $title;
    }

    return $post_title . ' | ' . get_bloginfo('name');
}, 25);

// ── Задвоенный разделитель ──────────────────────────────────
// В шаблоне Yoast приписка стоит через тире: «%%title%% — страхование
// %%sep%% %%sitename%%». Редактор стирает слово в карточке записи, тире
// остаётся, и выходит «Страхование багажа — — BSI Group».
// Разделитель Yoast может прийти HTML-сущностью (&#8212;).

function bsi_seo_collapse_separators($title): string
{
    $title = (string) $title;
    $sep = '(?:[—–|-]|&#821[12];|&[mn]dash;)';

    return preg_replace('/\s+' . $sep . '(?:\s+' . $sep . ')*\s+(' . $sep . ')\s+/u', ' $1 ', $title) ?? $title;
}

add_filter('wpseo_title', 'bsi_seo_collapse_separators', 99);
add_filter('wpseo_opengraph_title', 'bsi_seo_collapse_separators', 99);
add_filter('wpseo_twitter_title', 'bsi_seo_collapse_separators', 99);

// ── Заголовки ключевых лендингов ────────────────────────────
// Yoast собирает title из названия страницы: «Событийные туры — BSI»,
// 21 символ, из которых 5 — имя сайта. В выдаче помещается 60-70, и
// это место лучше занять словами, которые люди действительно вводят.
// Ключ — путь страницы (get_page_uri), как в bsi_seo_page_descriptions().

function bsi_seo_page_titles(): array
{
    return [
        'sobytiynye-tury' => 'Событийные туры — на концерты, Формулу-1 и матчи',
        'tury' => 'Туры по всему миру — подбор, цены и бронирование',
        'vizy' => 'Оформление визы — документы, сроки и стоимость',
        'obrazovanie-za-rubezhom' => 'Образование за рубежом — школы, лагеря и курсы',
        'strahovanie' => 'Страхование путешественников — полисы и цены',
        'turagenstvam' => 'Турагентствам — документы, обучение и сотрудничество',
        'bonusnaya-programma' => 'Бонусная программа турагентствам — комиссия и выплаты',
        'gde-kupit' => 'Где купить туры — офисы и агентства-партнёры',
        'fit' => 'Индивидуальные туры под заказ — маршрут и отели',
        'business' => 'Деловой туризм — MICE и корпоративные поездки',
        'business/bsimice' => 'BSI MICE — корпоративные мероприятия под ключ',
        'kontakty' => 'Контакты — офисы, телефоны и режим работы',
    ];
}

add_filter('wpseo_title', function ($title) {
    if (!is_page()) {
        return $title;
    }

    $post = get_queried_object();
    if (!($post instanceof WP_Post)) {
        return $title;
    }

    // Заголовок, заданный в Yoast вручную, важнее нашей заготовки.
    $manual = trim((string) get_post_meta($post->ID, '_yoast_wpseo_title', true));
    if ($manual !== '') {
        return $title;
    }

    $uri = untrailingslashit((string) get_page_uri($post));
    $map = bsi_seo_page_titles();

    if (!isset($map[$uri])) {
        return $title;
    }

    return $map[$uri] . ' | ' . get_bloginfo('name');
}, 22);

// ── Записи раздела «Турагентствам» (CPT documentation) ─────
// У страниц-списков (мероприятия, архив) нет контента, поэтому Yoast
// нечего обрезать в описание, а <title> сводится к имени записи.
// Ключ — путь записи (get_page_uri).

function bsi_seo_documentation_meta(): array
{
    return [
        'meropriyatiya' => [
            'title' => 'Мероприятия для турагентств — вебинары, семинары, рекламные туры',
            'description' => 'Мероприятия BSI Group для турагентств: вебинары, семинары, воркшопы, отраслевые события и рекламные туры. Расписание ближайших мероприятий и регистрация.',
        ],
        'meropriyatiya/arhiv' => [
            'title' => 'Архив мероприятий для турагентств — прошедшие вебинары и туры',
            'description' => 'Архив мероприятий BSI Group для турагентств: прошедшие вебинары, семинары, воркшопы и рекламные туры. Поиск по названию и фильтр по типу мероприятия.',
        ],
    ];
}

function bsi_seo_documentation_meta_current(): array
{
    if (!is_singular('documentation')) {
        return [];
    }

    $post = get_queried_object();
    if (!($post instanceof WP_Post)) {
        return [];
    }

    $uri = untrailingslashit((string) get_page_uri($post));
    $map = bsi_seo_documentation_meta();

    return $map[$uri] ?? [];
}

add_filter('wpseo_title', function ($title) {
    $meta = bsi_seo_documentation_meta_current();
    if (empty($meta['title'])) {
        return $title;
    }

    $post_id = (int) get_queried_object_id();
    if (trim((string) get_post_meta($post_id, '_yoast_wpseo_title', true)) !== '') {
        return $title;
    }

    return $meta['title'] . ' | ' . get_bloginfo('name');
}, 23);

add_filter('wpseo_metadesc', function ($desc) {
    $meta = bsi_seo_documentation_meta_current();
    if (empty($meta['description'])) {
        return $desc;
    }

    $post_id = (int) get_queried_object_id();
    if (trim((string) get_post_meta($post_id, '_yoast_wpseo_metadesc', true)) !== '') {
        return $desc;
    }

    return $meta['description'];
}, 23);

// ── Пагинация каталогов на шаблонах страниц ─────────────────
// Каталог образования листается через /page/N/, но для страницы Yoast
// отдаёт канонический адрес первой страницы и тот же <title>. Страницы
// 2+ схлопывались в дубль, а школы с них (47 из 58) теряли шанс попасть
// в индекс: ссылок на них больше нигде нет.

/**
 * Номер текущей страницы пагинации (1 — первая).
 */
function bsi_seo_page_number(): int
{
    $paged = (int) get_query_var('paged');
    if ($paged < 2) {
        $paged = (int) get_query_var('page');
    }

    return $paged > 1 ? $paged : 1;
}

add_filter('wpseo_canonical', function ($canonical) {
    $canonical = (string) $canonical;
    if (!is_page() || $canonical === '') {
        return $canonical;
    }

    $page = bsi_seo_page_number();
    if ($page < 2 || strpos($canonical, '/page/') !== false) {
        return $canonical;
    }

    return trailingslashit(trailingslashit($canonical) . 'page/' . $page);
}, 20);

add_filter('wpseo_title', function ($title) {
    $title = (string) $title;
    if (!is_page()) {
        return $title;
    }

    $page = bsi_seo_page_number();
    if ($page < 2) {
        return $title;
    }

    $suffix = ' — страница ' . $page;
    $brand  = ' | ' . get_bloginfo('name');

    if ($brand !== ' | ' && substr($title, -strlen($brand)) === $brand) {
        return substr($title, 0, -strlen($brand)) . $suffix . $brand;
    }

    return $title . $suffix;
}, 30);

add_filter('wpseo_metadesc', function ($desc) {
    $desc = (string) $desc;
    if (!is_page() || $desc === '') {
        return $desc;
    }

    $page = bsi_seo_page_number();
    if ($page < 2) {
        return $desc;
    }

    return bsi_seo_trim_description('Страница ' . $page . '. ' . $desc);
}, 30);

// ── Программы образования: страна в заголовке и своё описание ─
// Заголовок школы («ENFOREX Мадрид – летний лагерь») не содержал
// страны, а описание Yoast обрезал из контента на полуслове и одинаково
// начинал у всех программ одной школы.

/**
 * Название страны программы образования.
 */
function bsi_seo_education_country_name(int $post_id): string
{
    if (!$post_id || !function_exists('get_field')) {
        return '';
    }

    $country = get_field('education_country', $post_id);
    if ($country instanceof WP_Post) {
        $country = $country->ID;
    } elseif (is_array($country)) {
        $country = reset($country);
        if ($country instanceof WP_Post) {
            $country = $country->ID;
        }
    }

    $country_id = (int) $country;

    return $country_id ? trim(wp_strip_all_tags((string) get_the_title($country_id))) : '';
}

add_filter('wpseo_title', function ($title) {
    if (!is_singular('education')) {
        return $title;
    }

    $post_id = (int) get_queried_object_id();
    if (!$post_id || trim((string) get_post_meta($post_id, '_yoast_wpseo_title', true)) !== '') {
        return $title;
    }

    $country = bsi_seo_education_country_name($post_id);
    if ($country === '') {
        return $title;
    }

    $title = (string) $title;
    if (mb_stripos($title, $country) !== false) {
        return $title;
    }

    $brand = ' | ' . get_bloginfo('name');
    if ($brand !== ' | ' && substr($title, -strlen($brand)) === $brand) {
        return substr($title, 0, -strlen($brand)) . ', ' . $country . $brand;
    }

    return $title . ', ' . $country;
}, 26);

/**
 * Описание программы образования из полей: страна, возраст, цена.
 * Возвращает пустую строку, если данных не хватает на осмысленный текст.
 */
function bsi_seo_education_description(int $post_id): string
{
    if (!$post_id || !function_exists('get_field')) {
        return '';
    }

    $title   = trim(wp_strip_all_tags((string) get_the_title($post_id)));
    $country = bsi_seo_education_country_name($post_id);
    if ($title === '') {
        return '';
    }

    $facts = [];

    $programs = get_field('education_programs', $post_id);
    $programs = is_array($programs) ? $programs : [];

    $ages_min = [];
    $ages_max = [];
    $durations = [];
    foreach ($programs as $program) {
        if (!is_array($program)) {
            continue;
        }
        if (!empty($program['program_age_min'])) {
            $ages_min[] = (int) $program['program_age_min'];
        }
        if (!empty($program['program_age_max'])) {
            $ages_max[] = (int) $program['program_age_max'];
        }
        if (!empty($program['program_duration'])) {
            $durations[] = (int) $program['program_duration'];
        }
    }

    // Названия программ («испанский язык без мероприятий, без
    // проживания») в описание не годятся: длинные и служебные.
    $languages = wp_get_post_terms($post_id, 'education_language', ['fields' => 'names']);
    if (!is_wp_error($languages) && $languages) {
        $facts[] = 'языковые курсы (' . mb_strtolower(implode(', ', array_slice($languages, 0, 3))) . ')';
    }

    if ($ages_min && $ages_max) {
        $facts[] = 'возраст ' . min($ages_min) . '–' . max($ages_max) . ' лет';
    }

    // Поле называется program_price_per_week, но у части школ (Emerald
    // Cultural Institute и другие ирландские) в нём лежит цена за всю
    // программу: 236 422 / 339 978 / 437 673 ₽ для 2, 3 и 4 недель.
    // Писать «за неделю» нельзя — это обещание вдвое-вчетверо дешевле
    // фактического. Карточка каталога тоже пишет просто «от X ₽».
    $price = function_exists('bsi_education_display_price_rub')
        ? bsi_education_display_price_rub($post_id)
        : 0;
    if ($price > 0) {
        $price_fact = 'от ' . number_format($price, 0, ',', ' ') . ' ₽';
        if ($durations) {
            $min_duration = min($durations);
            $word = $min_duration === 1 ? 'недели' : 'недель';
            $price_fact .= ' за программу от ' . $min_duration . ' ' . $word;
        }
        $facts[] = $price_fact;
    }

    if (!$facts) {
        return '';
    }

    $head = $country !== '' ? $title . ', ' . $country : $title;

    return $head . ': ' . implode(', ', $facts) . '. Даты заездов, размещение и заявка — BSI Group.';
}

add_filter('wpseo_metadesc', function ($desc) {
    if (!is_singular('education')) {
        return $desc;
    }

    $post_id = (int) get_queried_object_id();
    if (!$post_id || trim((string) get_post_meta($post_id, '_yoast_wpseo_metadesc', true)) !== '') {
        return $desc;
    }

    $custom = bsi_seo_education_description($post_id);

    return $custom !== '' ? bsi_seo_trim_description($custom) : $desc;
}, 26);


// ── Страница курорта: заголовок, описание, sitemap ───────────
// Yoast для терма без своих настроек отдаёт «Архивы Лондон» —
// бесполезный тайтл. Собираем осмысленный из контекста курорта.

/**
 * Строка вида «Отдых в Лондоне: 41 достопримечательность, 117 экскурсий».
 */
function bsi_seo_resort_facts(int $term_id): string
{
    $facts = [];

    $sights = bsi_resort_count($term_id, 'sight');
    if ($sights > 0) {
        $facts[] = $sights . ' ' . bsi_seo_plural($sights, 'достопримечательность', 'достопримечательности', 'достопримечательностей');
    }

    $excursions = bsi_resort_count($term_id, 'excursion');
    if ($excursions > 0) {
        $facts[] = $excursions . ' ' . bsi_seo_plural($excursions, 'экскурсия', 'экскурсии', 'экскурсий');
    }

    $hotels = bsi_resort_count($term_id, 'hotel');
    if ($hotels > 0) {
        $facts[] = $hotels . ' ' . bsi_seo_plural($hotels, 'отель', 'отеля', 'отелей');
    }

    return implode(', ', $facts);
}

if (!function_exists('bsi_seo_plural')) {
    /**
     * Форма слова по числу: 1 отель, 2 отеля, 5 отелей.
     */
    function bsi_seo_plural(int $count, string $one, string $few, string $many): string
    {
        $mod10 = $count % 10;
        $mod100 = $count % 100;

        if ($mod10 === 1 && $mod100 !== 11) {
            return $one;
        }

        if (in_array($mod10, [2, 3, 4], true) && !in_array($mod100, [12, 13, 14], true)) {
            return $few;
        }

        return $many;
    }
}

add_filter('wpseo_title', function ($title) {
    if (!is_tax('resort')) {
        return $title;
    }

    $term_id = (int) get_queried_object_id();

    // Свой заголовок в Yoast важнее автоматики
    if (trim((string) get_term_meta($term_id, '_yoast_wpseo_title', true)) !== '') {
        return $title;
    }

    $locative = bsi_resort_locative($term_id);
    $term = get_term($term_id, 'resort');
    $name = ($term instanceof WP_Term) ? $term->name : '';

    if ($name === '') {
        return $title;
    }

    $context = bsi_resort_context($term_id);
    $country = (string) $context['country_title'];

    // Раздел курорта — свой заголовок под свой запрос
    $section = (string) get_query_var('resort_section');
    $sections = bsi_resort_sections();

    if ($section !== '' && isset($sections[$section])) {
        // Заголовок, заданный на терме, важнее автоматики
        $manual = bsi_resort_section_field($term_id, $section, 'seo_title');
        if ($manual !== '') {
            return $manual;
        }

        $subject = $locative !== '' ? $locative : $name;

        /* В шаблоне два плейсхолдера — предлог и название («Экскурсии %s %s»),
           как в bsi_resort_section_h1(). Одного аргумента sprintf не прощает и
           роняет страницу целиком. Предлог согласуем с названием:
           «во Флоренции», но «в Венеции». */
        $preposition = function_exists('bsi_seo_preposition_v') ? bsi_seo_preposition_v($subject) : 'в';

        $head = sprintf((string) $sections[$section]['title'], $preposition, $subject);
        $count = bsi_resort_count($term_id, (string) $sections[$section]['post_type']);

        if ($count > 0) {
            $head .= ' — ' . $count . ' ' . bsi_seo_plural($count, ...$sections[$section]['plural']);
        }

        return $head . ' | ' . get_bloginfo('name');
    }

    $head = $locative !== '' ? 'Отдых ' . bsi_seo_preposition_v($locative) . ' ' . $locative : $name;
    if ($country !== '') {
        $head .= ' (' . $country . ')';
    }

    return $head . ': что посмотреть и куда съездить | ' . get_bloginfo('name');
}, 26);

add_filter('wpseo_metadesc', function ($desc) {
    if (!is_tax('resort')) {
        return $desc;
    }

    $term_id = (int) get_queried_object_id();

    if (trim((string) get_term_meta($term_id, '_yoast_wpseo_metadesc', true)) !== '') {
        return $desc;
    }

    $term = get_term($term_id, 'resort');
    if (!($term instanceof WP_Term)) {
        return $desc;
    }

    $section = (string) get_query_var('resort_section');
    $sections = bsi_resort_sections();

    if ($section !== '' && isset($sections[$section])) {
        $manual = bsi_resort_section_field($term_id, $section, 'seo_desc');
        if ($manual !== '') {
            return bsi_seo_trim_description($manual);
        }

        $term = get_term($term_id, 'resort');
        $locative = bsi_resort_locative($term_id);
        $subject = $locative !== '' ? $locative : (($term instanceof WP_Term) ? $term->name : '');
        $count = bsi_resort_count($term_id, (string) $sections[$section]['post_type']);

        if ($subject === '' || $count === 0) {
            return $desc;
        }

        return bsi_seo_trim_description(sprintf(
            '%d %s в %s: описания, цены и бронирование. Подбор и заявка — BSI Group.',
            $count,
            bsi_seo_plural($count, ...$sections[$section]['plural']),
            $subject
        ));
    }

    // Описание курорта — лучший источник, если оно есть
    $own = function_exists('get_field') ? trim((string) get_field('resort_excerpt', 'resort_' . $term_id)) : '';
    if ($own === '') {
        $own = trim(wp_strip_all_tags(bsi_resort_description_text($term_id)));
    }

    if ($own !== '') {
        return bsi_seo_trim_description($own);
    }

    $locative = bsi_resort_locative($term_id);
    $facts = bsi_seo_resort_facts($term_id);

    if ($facts === '') {
        return $desc;
    }

    $head = $locative !== '' ? 'Отдых ' . bsi_seo_preposition_v($locative) . ' ' . $locative : $term->name;

    return bsi_seo_trim_description($head . ': ' . $facts . '. Карта, описания и бронирование — BSI Group.');
}, 26);

// Пустые курорты в sitemap не отдаём — там нечего индексировать
add_filter('wpseo_exclude_from_sitemap_by_term_ids', function ($excluded) {
    $thin = bsi_resort_thin_term_ids();

    if (empty($thin)) {
        return $excluded;
    }

    return array_merge(is_array($excluded) ? $excluded : [], $thin);
});


// ── Раздел курорта: крошки и canonical ──────────────────────
// Yoast знает только терм курорта, поэтому раздел («Экскурсии»)
// не попадал ни в видимые крошки, ни в BreadcrumbList.

add_filter('wpseo_breadcrumb_links', function ($links) {
    $section = (string) get_query_var('resort_section');
    if ($section === '' || !is_array($links) || empty($links)) {
        return $links;
    }

    $sections = bsi_resort_sections();
    if (!isset($sections[$section])) {
        return $links;
    }

    $term_id = (int) get_queried_object_id();
    $term = get_term($term_id, 'resort');
    if (!($term instanceof WP_Term)) {
        return $links;
    }

    /* Крошка курорта была последней — ей нужна ссылка */
    $last_key = array_key_last($links);
    if (is_array($links[$last_key]) && empty($links[$last_key]['url'])) {
        $links[$last_key]['url'] = bsi_resort_url($term_id);
    }

    /* В крошке — короткое имя раздела: город уже стоит предыдущей крошкой */
    $links[] = [
        'url' => bsi_resort_section_url($term_id, $section),
        'text' => (string) $sections[$section]['crumb'],
    ];

    return $links;
}, 21);

add_filter('wpseo_canonical', function ($canonical) {
    $section = (string) get_query_var('resort_section');

    if ($section !== '') {
        // Yoast отдаёт адрес самого терма — для раздела это дубль
        $url = bsi_resort_section_url((int) get_queried_object_id(), $section);
        if ($url === '') {
            return $canonical;
        }

        $paged = max(1, (int) get_query_var('paged'));

        return $paged > 1 ? trailingslashit($url) . 'page/' . $paged . '/' : $url;
    }

    /* Каталог страны, отфильтрованный по курорту, дублирует раздел курорта:
       /country/velikobritaniya/ekskursii/?resort=174 → страница Лондона. */
    $resort_id = isset($_GET['resort']) ? (int) $_GET['resort'] : 0;
    if ($resort_id <= 0) {
        return $canonical;
    }

    $map = [
        'country_excursions' => 'ekskursii',
        'country_sights' => 'dostoprimechatelnosti',
    ];

    foreach ($map as $query_var => $section_slug) {
        if (get_query_var($query_var) === '') {
            continue;
        }

        $url = bsi_resort_section_url($resort_id, $section_slug);
        if ($url !== '') {
            return $url;
        }
    }

    return $canonical;
}, 20);
