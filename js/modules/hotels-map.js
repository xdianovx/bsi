/**
 * Карта каталога отелей: метки всех отелей текущей выдачи.
 *
 * Координаты приходят вместе с карточками списка, поэтому карта рисуется
 * из тех же данных, что и сетка — дополнительных запросов нет.
 * Каталог подгружается без перезагрузки, поэтому карта пересобирается
 * после каждой подмены разметки (см. js/modules/ajax/hotels-api-catalog.js).
 */

const escapeHtml = (value) =>
  String(value ?? "").replace(/[&<>"']/g, (char) => {
    const map = { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#039;" };
    return map[char];
  });

/** Точки ближе этого считаем одной: примерно десяток метров. */
const SAME_SPOT = 0.0002;

/** Разброс координат в наборе — по нему видно, распадётся ли кластер. */
const spread = (features) => {
  const lngs = features.map((f) => f.geometry.coordinates[0]);
  const lats = features.map((f) => f.geometry.coordinates[1]);

  return Math.max(Math.max(...lngs) - Math.min(...lngs), Math.max(...lats) - Math.min(...lats));
};

/**
 * Прямоугольник вокруг всех меток с запасом по краям.
 *
 * Запас берём долей самого прямоугольника: иначе метки у границы упираются
 * в край карты, а подпись с ценой уезжает за него.
 */
const boundsOf = (points) => {
  const lats = points.map((point) => point.lat);
  const lngs = points.map((point) => point.lng);

  const north = Math.max(...lats);
  const south = Math.min(...lats);
  const east = Math.max(...lngs);
  const west = Math.min(...lngs);

  const padLat = Math.max((north - south) * 0.12, 0.004);
  const padLng = Math.max((east - west) * 0.12, 0.004);

  return [
    [west - padLng, north + padLat],
    [east + padLng, south - padLat],
  ];
};

/** Короткая цена для метки: «от 94 $ за ночь» → «от 94 $». */
const shortPrice = (price) => String(price || "").replace(/\s*за ночь$/, "");

/** Самая низкая цена группы. Рубли с валютой не сравниваем: есть рубли — берём только их. */
const lowestPrice = (points) => {
  const prices = points.map((point) => shortPrice(point.price)).filter(Boolean);
  const rub = prices.filter((price) => price.includes("₽"));
  const amount = (price) => Number(price.replace(/\D/g, ""));

  return (rub.length ? rub : prices).sort((a, b) => amount(a) - amount(b))[0] || "";
};

/**
 * Снимок отеля в карточке метки. Сразу он есть только у отелей текущей
 * страницы каталога, остальным подгружаем при наведении. Нет фото — значок.
 */
const NO_PHOTO = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14.564 14.558a3 3 0 1 1-4.122-4.121"/><path d="m2 2 20 20"/><path d="M20 20H4a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2h1.997a2 2 0 0 0 .819-.175"/><path d="M9.695 4.024A2 2 0 0 1 10.004 4h3.993a2 2 0 0 1 1.76 1.05l.486.9A2 2 0 0 0 18.003 7H20a2 2 0 0 1 2 2v7.344"/></svg>';

const SPINNER = '<span class="hotels-map__pin-spinner"></span>';

/** Показывает снимок в карточке: пока грузится — лоадер, не загрузился — значок. */
const showPhoto = async (box, point) => {
  if (box.dataset.state) return;

  box.dataset.state = "loading";
  box.innerHTML = SPINNER;
  await loadPhoto(point);

  // Хаб не ответил — при следующем наведении спросим снова.
  const retry = !point.photo && !point.photoRequest;

  if (point.photo) {
    const img = new Image();
    img.alt = "";
    img.src = point.photo;
    const loaded = await new Promise((resolve) => {
      img.onload = () => resolve(true);
      img.onerror = () => resolve(false);
    });
    if (loaded) box.replaceChildren(img);
    else box.innerHTML = NO_PHOTO;
  } else {
    box.innerHTML = NO_PHOTO;
  }

  box.dataset.state = retry ? "" : "ready";
};

/** Спрашивает снимок один раз на отель и запоминает в точке: метки пересоздаются при зуме. */
const loadPhoto = async (point) => {
  if (point.photo || !point.id || !window.ajax?.url) return;

  point.photoRequest ??= fetch(window.ajax.url, {
    method: "POST",
    body: new URLSearchParams({ action: "bsi_hotels_api_photo", id: String(point.id) }),
    credentials: "same-origin",
  }).then((response) => response.json());

  try {
    const json = await point.photoRequest;
    point.photo = json?.data?.photo || "";
  } catch (error) {
    // Хаб не ответил — спросим при следующем наведении.
    point.photoRequest = null;
  }
};

const STAR = '<svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><path d="M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.123 2.123 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.123 2.123 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.122 2.122 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.122 2.122 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.122 2.122 0 0 0 1.597-1.16z"/></svg>';

/**
 * Ставит карточку так, чтобы она не уходила за край карты: сверху тесно — под
 * меткой, тесно с обеих сторон (низкая карта на странице отеля) — фото сбоку.
 */
const placeCard = (el) => {
  const card = el.querySelector(".hotels-map__pin-card");
  let box = el.closest("ymaps3");
  while (box?.parentElement?.closest("ymaps3")) box = box.parentElement.closest("ymaps3");
  if (!card || !box) return;

  const map = box.getBoundingClientRect();
  const pin = el.getBoundingClientRect();
  const above = pin.top - Math.max(map.top, 0);
  const below = Math.min(map.bottom, window.innerHeight) - pin.bottom;

  card.classList.remove("is-compact");
  card.classList.toggle("is-compact", Math.max(above, below) < card.offsetHeight + 16);

  const { offsetWidth: width, offsetHeight: height } = card;
  const center = pin.left + pin.width / 2;
  const left = Math.min(Math.max(center - width / 2, map.left + 8), map.right - width - 8);

  card.classList.toggle("is-below", above < height + 16 && below > above);
  card.style.marginLeft = `${left - (center - width / 2)}px`;
};

export const markerElement = (point) => {
  const el = document.createElement("a");
  el.className = point.price ? "hotels-map__pin hotels-map__pin--price" : "hotels-map__pin";
  el.href = point.url || "#";

  // Цена стоит прямо на метке, пока метки не сгрудились: плотные группы
  // прячет кластеризация, поэтому отдельная метка почти всегда свободна.
  const label = point.price
    ? `<span class="hotels-map__pin-label">${escapeHtml(shortPrice(point.price))}</span>`
    : '<span class="hotels-map__pin-dot"></span>';

  el.innerHTML = `
    ${label}
    <span class="hotels-map__pin-card">
      <span class="hotels-map__pin-photo">${SPINNER}</span>
      <span class="hotels-map__pin-text">
        ${point.stars ? `<span class="hotels-map__pin-stars">${STAR.repeat(point.stars)}</span>` : ""}
        <span class="hotels-map__pin-name">${escapeHtml(point.name)}</span>
        ${point.city ? `<span class="hotels-map__pin-city">${escapeHtml(point.city)}</span>` : ""}
        ${point.price ? `<span class="hotels-map__pin-price">${escapeHtml(shortPrice(point.price))} <span class="hotels-map__pin-night">за ночь</span></span>` : ""}
      </span>
    </span>
  `;

  el.addEventListener("mouseenter", () => {
    placeCard(el);
    showPhoto(el.querySelector(".hotels-map__pin-photo"), point);
  });

  return el;
};

/** Слой меток: обычный и поднятый при наведении. */
export const BASE_Z = 1000;
const HOVER_Z = 9999;

/**
 * Метки лежат в общем слое карты: соседние точки перекрывают раскрытую
 * карточку. Поднимаем наведённую метку над остальными — и в слое карты,
 * и в самом DOM, потому что каждый маркер сидит в своей обёртке.
 */
export const liftOnHover = (marker, element, signal) => {
  const lift = (up) => {
    marker.update({ zIndex: up ? HOVER_Z : BASE_Z });
    if (element.parentElement) {
      element.parentElement.style.zIndex = up ? String(HOVER_Z) : "";
    }
  };

  element.addEventListener("mouseenter", () => lift(true), { signal });
  element.addEventListener("mouseleave", () => lift(false), { signal });
};

/** Просвет между соседними метками, px. */
const GAP = 4;

/** Высота метки и ширина знака при кегле 12px — с запасом, чтобы метки не касались. */
const PIN_HEIGHT = 28;
const CHAR_WIDTH = 7.5;

/** Ширина метки на экране: у группы — кружок с числом и цена, у отеля — цена. */
const widthOf = ({ features, price }) => {
  const text = price.length * CHAR_WIDTH;
  if (features.length === 1) return price ? text + 20 : 14;

  return Math.max(20, 10 + String(features.length).length * CHAR_WIDTH) + 8 + (price ? text + 10 : 0);
};

const merge = (a, b) => {
  const features = a.features.concat(b.features);
  const part = b.features.length / features.length;

  return {
    x: a.x + (b.x - a.x) * part,
    y: a.y + (b.y - a.y) * part,
    features,
    price: lowestPrice(features.map((feature) => feature.properties)),
  };
};

/**
 * Вблизи отели стоят по отдельности, даже если метки немного заходят друг на
 * друга. С масштаба улиц распадаются небольшие группы, с масштаба домов — все:
 * раньше плотный центр города превращался бы в кашу. Вместе остаются только
 * отели почти в одной точке, где одна метка закрыла бы другую целиком.
 */
const STREET_ZOOM = 15;
const HOUSE_ZOOM = 17;
const SMALL_GROUP = 4;
const CLOSE_X = 32;
const CLOSE_Y = 14;

const overlap = (a, b, close) => {
  const x = Math.abs(a.x - b.x);
  const y = Math.abs(a.y - b.y);

  return close
    ? x < CLOSE_X && y < CLOSE_Y
    : y < PIN_HEIGHT + GAP && x < (widthOf(a) + widthOf(b)) / 2 + GAP;
};

/**
 * Группировка для YMapClusterer: объединяет только метки, которые на экране
 * задевают друг друга. Штатная clusterByGrid делит карту на квадраты и ширины
 * метки не знает — широкие капсулы с ценой ложились одна на другую.
 *
 * Считаем сразу по всем точкам и запоминаем на каждый масштаб: при сдвиге
 * карты группы не меняются. Рисуем только то, что попадает в окно.
 */
const clusterByOverlap = (features) => {
  const byZoom = new Map();

  const group = (items, close) => {
    // Сначала по мелкой сетке: сравнивать тысячу точек каждую с каждой долго.
    const cellSize = close ? CLOSE_Y : PIN_HEIGHT;
    const cells = new Map();
    items.forEach((item) => {
      const key = `${Math.floor(item.x / cellSize)}:${Math.floor(item.y / cellSize)}`;
      const cell = cells.get(key);
      cells.set(key, cell ? merge(cell, item) : item);
    });

    // Объединённая метка шире и стоит в новом месте — сверяем её с остальными заново.
    const queue = [...cells.values()].sort((a, b) => a.features.length - b.features.length);
    const done = [];
    while (queue.length) {
      const item = queue.pop();
      const hit = done.findIndex((other) => overlap(item, other, close));
      if (hit === -1) done.push(item);
      else queue.push(merge(done.splice(hit, 1)[0], item));
    }

    return done;
  };

  const build = (projection, zoom) => {
    // Мир Яндекса — от −1 до 1, на экране это 256px на нулевом масштабе.
    const scale = 128 * 2 ** zoom;
    const toItem = (feature) => {
      const world = projection.toWorldCoordinates(feature.geometry.coordinates);

      return { x: world.x * scale, y: world.y * scale, features: [feature], price: shortPrice(feature.properties.price) };
    };

    let done = group(features.map(toItem), zoom >= HOUSE_ZOOM);
    if (zoom >= STREET_ZOOM && zoom < HOUSE_ZOOM) {
      done = done.flatMap((item) =>
        item.features.length > 1 && item.features.length <= SMALL_GROUP
          ? group(item.features.map(toItem), true)
          : [item],
      );
    }

    return done.map((item) => {
      const world = { x: item.x / scale, y: item.y / scale };

      return {
        world,
        lnglat: item.features.length === 1
          ? item.features[0].geometry.coordinates
          : projection.fromWorldCoordinates(world),
        clusterId: item.features.map((feature) => feature.id).join("-"),
        features: item.features,
      };
    });
  };

  return {
    // `features` из аргументов не берём: туда приходят только точки в окне карты.
    render({ map }) {
      const zoom = Math.floor(map.zoom * 2) / 2;
      if (!byZoom.has(zoom)) byZoom.set(zoom, build(map.projection, zoom));

      const scale = 128 * 2 ** map.zoom;
      const center = map.projection.toWorldCoordinates(map.center);

      return byZoom.get(zoom).filter(
        ({ world }) =>
          Math.abs(world.x - center.x) * scale < map.size.x / 2 + 100 &&
          Math.abs(world.y - center.y) * scale < map.size.y / 2 + 100,
      );
    },
  };
};

/** Слушатели прошлой карты: каталог перерисовывается, старые надо снимать. */
let listeners = null;

/** Карта на странице. При отборе меняем на ней только метки: создавать её заново долго. */
let current = null;

/* Карта охватывает все метки выборки: одна точка — крупный план, разбросаны
   по стране — общий. Отступы, чтобы крайние метки не липли к краю. */
const locationOf = (points) => {
  const lngs = points.map((point) => point.lng);
  const lats = points.map((point) => point.lat);
  const tight = Math.max(Math.max(...lngs) - Math.min(...lngs), Math.max(...lats) - Math.min(...lats)) < SAME_SPOT;

  return tight
    ? { center: [points[0].lng, points[0].lat], zoom: 15 }
    : { bounds: boundsOf(points), padding: { top: 48, bottom: 48, left: 48, right: 48 } };
};

/* Без группировки метки ложатся друг на друга даже у пары десятков отелей.
   Пакет внешний — не загрузился, рисуем метки поштучно. */
const loadClusterer = async (points) => {
  if (points.length < 2) return null;

  try {
    if (typeof ymaps3.import.registerCdn === "function") {
      ymaps3.import.registerCdn("https://cdn.jsdelivr.net/npm/{package}", "@yandex/ymaps3-clusterer@0.0");
    }
    return await ymaps3.import("@yandex/ymaps3-clusterer");
  } catch (error) {
    return null;
  }
};

export const initHotelsMap = async () => {
  const container = document.querySelector(".js-hotels-map");
  const data = document.querySelector(".js-hotels-map-data");

  if (!container || !data) return;

  let points;
  try {
    points = JSON.parse(data.textContent || "[]");
  } catch (error) {
    return;
  }

  if (!points.length || typeof ymaps3 === "undefined") return;

  if (current?.container === container) {
    current.show(points);
    return;
  }

  current = null;

  listeners?.abort();
  listeners = new AbortController();
  const { signal } = listeners;

  try {
    await ymaps3.ready;
  } catch (error) {
    return;
  }

  const { YMap, YMapDefaultSchemeLayer, YMapDefaultFeaturesLayer, YMapMarker, YMapControls } = ymaps3;

  // Кнопки зума живут в отдельном пакете темы — без них останется только
  // перетаскивание и двойной клик.
  let YMapZoomControl;
  try {
    if (typeof ymaps3.import.registerCdn === "function") {
      ymaps3.import.registerCdn("https://cdn.jsdelivr.net/npm/{package}", "@yandex/ymaps3-default-ui-theme@0.0");
    }
    ({ YMapZoomControl } = await ymaps3.import("@yandex/ymaps3-default-ui-theme"));
  } catch (error) {
    YMapZoomControl = null;
  }

  const firstClusterer = await loadClusterer(points);

  // Пока грузились пакеты, каталог перерисовали — карту строит новый вызов.
  if (signal.aborted) return;

  let location = locationOf(points);

  // Колесо перехватываем только после клика по карте, иначе страница
  // перестаёт прокручиваться над ней.
  const CALM = ["drag", "dblClick", "pinchZoom"];
  const ACTIVE = ["drag", "dblClick", "pinchZoom", "scrollZoom"];

  /* Список отелей кластера, который не разъезжается по зуму. */
  const popup = document.createElement("div");
  popup.className = "hotels-map__popup";
  popup.hidden = true;
  container.append(popup);

  const showList = (list) => {
    popup.innerHTML = `
      <button class="hotels-map__popup-close" type="button" aria-label="Закрыть">&times;</button>
      <p class="hotels-map__popup-title">Отелей в этой точке: ${list.length}</p>
      <div class="hotels-map__popup-list">
        ${list
          .map(
            (point) => `
          <a class="hotels-map__popup-item" href="${escapeHtml(point.url || "#")}">
            <b>${escapeHtml(point.name)}${point.stars ? ` ${point.stars}*` : ""}</b>
            ${point.price ? `<span>${escapeHtml(point.price)}</span>` : ""}
          </a>`,
          )
          .join("")}
      </div>
    `;
    popup.hidden = false;
  };

  popup.addEventListener("click", (event) => {
    if (event.target.closest(".hotels-map__popup-close")) popup.hidden = true;
  });

  try {
    const map = new YMap(container, { location, behaviors: CALM });

    /* Пока карта строится, контейнер может ещё не знать своей высоты — в этот
       момент охват считается по нулевому размеру и метки уезжают из кадра.
       Повторяем установку, когда размеры уже известны и при их изменении. */
    const fit = () => map.setLocation({ ...location, duration: 0 });

    requestAnimationFrame(fit);

    const resizer = new ResizeObserver(fit);
    resizer.observe(container);
    signal.addEventListener("abort", () => resizer.disconnect());

    map.addChild(new YMapDefaultSchemeLayer());
    map.addChild(new YMapDefaultFeaturesLayer());

    if (YMapZoomControl && YMapControls) {
      map.addChild(new YMapControls({ position: "right" }).addChild(new YMapZoomControl({})));
    }

    container.addEventListener("mousedown", () => map.setBehaviors?.(ACTIVE), { signal });
    document.addEventListener(
      "click",
      (event) => {
        if (!container.contains(event.target)) map.setBehaviors?.(CALM);
      },
      { signal },
    );

    /* Наведение на карточку в списке подсвечивает метку отеля, а если он
       в группе — всю группу. Метки пересоздаются при зуме, поэтому помним
       выбранный отель и сверяем с ним каждую новую. */
    let marks = [];
    let hovered = "";

    const paint = ({ element, ids }) => {
      const active = hovered !== "" && ids.has(hovered);
      if (active === element.classList.contains("is-active")) return;

      element.classList.toggle("is-active", active);
      // Вблизи метки заходят друг на друга — подсвеченная лежит сверху.
      if (element.parentElement) element.parentElement.style.zIndex = active ? String(HOVER_Z) : "";
    };
    const remember = (element, points) => {
      const mark = { element, ids: new Set(points.map((point) => String(point.id))) };
      marks.push(mark);
      paint(mark);
    };
    const highlight = (id) => {
      if (id === hovered) return;
      hovered = id;
      marks.forEach(paint);
    };

    document.addEventListener(
      "mouseover",
      (event) => highlight(event.target.closest?.(".api-row[data-hotel]")?.dataset.hotel || ""),
      { signal },
    );
    document.documentElement.addEventListener("mouseleave", () => highlight(""), { signal });

    const createMarker = (point) => {
      const element = markerElement(point);
      remember(element, [point]);
      const marker = new YMapMarker(
        { coordinates: [point.lng, point.lat], mapFollowsOnClick: false, zIndex: BASE_Z },
        element,
      );

      liftOnHover(marker, element, signal);

      return marker;
    };

    let layers = [];
    const add = (layer) => {
      map.addChild(layer);
      layers.push(layer);
    };

    const draw = (points, clusterer) => {
      if (clusterer) {
        const features = points.map((point, index) => ({
          type: "Feature",
          id: String(index),
          geometry: { type: "Point", coordinates: [point.lng, point.lat] },
          properties: point,
        }));

        add(
          new clusterer.YMapClusterer({
            method: clusterByOverlap(features),
            features,
            marker: (feature) => createMarker(feature.properties),
            cluster: (coordinates, features) => {
              const element = document.createElement("div");
              element.className = "hotels-map__cluster";

              const price = lowestPrice(features.map((feature) => feature.properties));
              element.innerHTML = `
                <span class="hotels-map__cluster-count">${features.length}</span>
                ${price ? `<span class="hotels-map__cluster-price">${escapeHtml(price)}</span>` : ""}
              `;

              remember(element, features.map((feature) => feature.properties));

              element.addEventListener("click", () => {
                /* Отели одного комплекса стоят в одной точке, и увеличение такую
                   группу не разбивает — показываем список прямо на карте. */
                if (spread(features) < SAME_SPOT) {
                  showList(features.map((feature) => feature.properties));
                  return;
                }

                map.setLocation({ center: coordinates, zoom: map.zoom + 2, duration: 300 });
              });

              return new YMapMarker({ coordinates, zIndex: BASE_Z }, element);
            },
          }),
        );
      } else {
        points.forEach((point) => add(createMarker(point)));
      }
    };

    draw(points, firstClusterer);

    let turn = 0;
    const show = async (points) => {
      const ticket = ++turn;
      const clusterer = await loadClusterer(points);
      if (ticket !== turn || signal.aborted) return;

      popup.hidden = true;
      layers.forEach((layer) => map.removeChild(layer));
      layers = [];
      marks = [];
      location = locationOf(points);
      draw(points, clusterer);
      fit();
    };

    current = { container, show };
  } catch (error) {
    container.remove();
  }
};
