/**
 * Карты OpenStreetMap через API Яндекса.
 *
 * Повторяет ту часть API ymaps3, которой пользуются maps.js, sights-map.js и
 * hotels-map.js, а рисует через MapLibre + OpenFreeMap. Модули карт не меняются.
 * Подключается обычным тегом в footer.php, в сборку webpack не входит.
 */
(() => {
  const gl = window.maplibregl;
  if (!gl) return;

  const STYLE = "https://tiles.openfreemap.org/styles/bright";

  // Тайл Яндекса — 256px, MapLibre — 512px: тот же масштаб на единицу меньше.
  const ZOOM_SHIFT = 1;

  /** Подписи по-русски, где перевод есть в OSM; иначе латиница или местное имя. */
  const russianLabels = (map) => {
    map.getStyle().layers.forEach((layer) => {
      const field = layer.layout?.["text-field"];
      if (layer.type !== "symbol" || !field || !JSON.stringify(field).includes("name")) return;
      map.setLayoutProperty(layer.id, "text-field", [
        "coalesce",
        ["get", "name:ru"],
        ["get", "name:en"],
        ["get", "name:latin"],
        ["get", "name"],
      ]);
    });
  };

  // Яндекс: [[запад, север], [восток, юг]]; MapLibre: [[запад, юг], [восток, север]].
  const toBounds = ([[west, north], [east, south]]) => [[west, south], [east, north]];

  // Каталог отелей пересобирает карту после каждого отбора. Прежние карты закрываем:
  // браузер держит ограниченное число WebGL-контекстов.
  let alive = [];
  const closeDetached = () => {
    alive = alive.filter((map) => {
      if (map.getContainer().isConnected) return true;
      map.remove();
      return false;
    });
  };

  class YMap {
    constructor(container, { location, behaviors = [] }) {
      closeDetached();

      const view = location.bounds
        ? { bounds: toBounds(location.bounds), fitBoundsOptions: { padding: location.padding || 0 } }
        : { center: location.center, zoom: location.zoom - ZOOM_SHIFT };

      this.gl = new gl.Map({
        container,
        style: STYLE,
        dragRotate: false,
        pitchWithRotate: false,
        touchPitch: false,
        attributionControl: { compact: true },
        ...view,
      });
      alive.push(this.gl);
      this.gl.touchZoomRotate.disableRotation();
      this.gl.once("style.load", () => russianLabels(this.gl));
      this.setBehaviors(behaviors);
    }

    get zoom() {
      return this.gl.getZoom() + ZOOM_SHIFT;
    }

    setBehaviors(list) {
      const toggle = (handler, on) => (on ? handler.enable() : handler.disable());
      toggle(this.gl.dragPan, list.includes("drag"));
      toggle(this.gl.doubleClickZoom, list.includes("dblClick"));
      toggle(this.gl.touchZoomRotate, list.includes("pinchZoom"));
      toggle(this.gl.scrollZoom, list.includes("scrollZoom"));
      this.gl.touchZoomRotate.disableRotation();
    }

    setLocation({ bounds, center, zoom, padding = 0, duration = 0 }) {
      if (bounds) this.gl.fitBounds(toBounds(bounds), { padding, duration });
      else this.gl.easeTo({ center, zoom: zoom - ZOOM_SHIFT, duration });
    }

    addChild(child) {
      child.attach?.(this.gl);
      return this;
    }
  }

  // Слои карты у MapLibre приходят вместе со стилем.
  class EmptyLayer {}

  class YMapMarker {
    constructor({ coordinates, zIndex }, element) {
      // Левый верхний угол элемента стоит в координате, как у Яндекса. Класс с
      // «ymaps3» нужен sights-map.js: по нему он находит обёртку метки.
      this.root = document.createElement("div");
      this.root.className = "ymaps3-osm-marker";
      this.root.append(element);
      this.marker = new gl.Marker({ element: this.root, anchor: "top-left" }).setLngLat(coordinates);
      this.update({ zIndex });
    }

    update({ zIndex }) {
      if (zIndex !== undefined) this.root.style.zIndex = String(zIndex);
    }

    attach(map) {
      this.marker.addTo(map);
    }

    remove() {
      this.marker.remove();
    }
  }

  class YMapDefaultMarker {
    constructor({ coordinates }) {
      this.marker = new gl.Marker().setLngLat(coordinates);
    }

    attach(map) {
      this.marker.addTo(map);
    }
  }

  class YMapControls {
    addChild(child) {
      this.child = child;
      return this;
    }

    attach(map) {
      this.child?.attach?.(map);
    }
  }

  class YMapZoomControl {
    attach(map) {
      map.addControl(new gl.NavigationControl({ showCompass: false }), "top-right");
    }
  }

  /** Кластеры по сетке: точки одной клетки gridSize×gridSize пикселей — одна группа. */
  class YMapClusterer {
    constructor({ method, features, marker, cluster }) {
      Object.assign(this, { gridSize: method.gridSize, features, marker, cluster });
      this.shown = [];
    }

    attach(map) {
      this.map = map;
      this.draw();
      map.on("zoomend", () => this.draw());
    }

    draw() {
      const zoom = Math.round(this.map.getZoom());
      if (zoom === this.drawnZoom) return;
      this.drawnZoom = zoom;

      const world = 512 * 2 ** zoom;
      const cells = new Map();
      this.features.forEach((feature) => {
        const { x, y } = gl.MercatorCoordinate.fromLngLat(feature.geometry.coordinates);
        const key = `${Math.floor((x * world) / this.gridSize)}:${Math.floor((y * world) / this.gridSize)}`;
        if (!cells.has(key)) cells.set(key, []);
        cells.get(key).push(feature);
      });

      this.shown.forEach((item) => item.remove());
      this.shown = [...cells.values()].map((group) => {
        const average = (axis) =>
          group.reduce((sum, f) => sum + f.geometry.coordinates[axis], 0) / group.length;
        const item =
          group.length === 1 ? this.marker(group[0]) : this.cluster([average(0), average(1)], group);
        item.attach(this.map);
        return item;
      });
    }
  }

  const packages = {
    "@yandex/ymaps3-default-ui-theme": { YMapDefaultMarker, YMapZoomControl },
    "@yandex/ymaps3-clusterer": { YMapClusterer, clusterByGrid: (options) => options },
  };

  window.ymaps3 = {
    ready: Promise.resolve(),
    import: async (name) => packages[name],
    YMap,
    YMapMarker,
    YMapControls,
    YMapDefaultSchemeLayer: EmptyLayer,
    YMapDefaultFeaturesLayer: EmptyLayer,
  };
})();
