/**
 * Гости заезда: взрослые и возраст детей.
 *
 * `ages` — возраст каждого ребёнка, null значит «ещё не выбран». Число детей —
 * длина массива, отдельно его не храним. Без возраста хаб смешивает тарифы всех
 * возрастов и отдаёт цену младенца, поэтому запрос с null отправлять нельзя.
 *
 * Без DOM и сети: проверяется в Node.
 */

/* Пределы хаба. Гость от 16 лет — взрослый. */
export const ADULTS = [1, 6];
export const CHILDREN_MAX = 3;
export const AGE_MAX = 15;

/** Город вылета по умолчанию. */
export const HOME_TOWN = "moscow";

const parseAge = (text) => (/^\d{1,2}$/.test(text) && Number(text) <= AGE_MAX ? Number(text) : null);

/** Дети из адреса: children=2&ages=5,14. Непонятный возраст — null, ребёнок не теряется. */
export const readAges = (query) => {
  const listed = query.get("ages") ? query.get("ages").split(",").map((text) => parseAge(text.trim())) : [];
  const asked = Number.parseInt(query.get("children") || "", 10) || 0;
  const count = Math.min(CHILDREN_MAX, Math.max(asked, listed.length));
  return Array.from({ length: count }, (_, index) => listed[index] ?? null);
};

/** Возраст известен у всех детей — можно спрашивать цену. */
export const agesReady = (ages) => ages.every((age) => age !== null);

/** Гости и перелёт для запроса. Детей нет — нет и поля. */
export const partyParams = ({ adults, ages, flight, town = HOME_TOWN }) => {
  if (!agesReady(ages)) throw new Error("Возраст детей не выбран");
  return {
    adults: String(adults),
    ...(ages.length ? { child_ages: ages.join(",") } : {}),
    ...(flight ? { flight: "1", flight_from: town } : {}),
  };
};

/** Дети в адрес страницы. Невыбранный возраст остаётся пустым местом: «5,». */
export const writeAges = (params, ages) => {
  params.delete("children");
  params.delete("ages");
  if (!ages.length) return;
  params.set("children", String(ages.length));
  if (ages.some((age) => age !== null)) params.set("ages", ages.map((age) => age ?? "").join(","));
};
