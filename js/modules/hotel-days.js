/**
 * Свободные и занятые дни в календаре заезда. Пометка верна только для того числа ночей,
 * на которое спрашивали, поэтому выбор она не запрещает.
 *
 * Без DOM и сети: проверяется в Node.
 */

const DEFAULT_NIGHTS = 7;

/** На сколько ночей спрашивать: выбранный срок, а пока не выбран — неделя или минимум тура. */
export const nightsToAsk = ({ nights, chosen, min }) => (chosen ? nights : Math.max(DEFAULT_NIGHTS, min || 0));

/** Мест точно нет. Месяц не загружен или ответ неполный — неизвестно, не помечаем. */
export const isSoldOut = (iso, month) => Boolean(month?.complete) && !month.days.includes(iso);

/** Места точно есть. Верно и для неполного ответа: дата в нём продаётся. */
export const isFree = (iso, month) => Boolean(month?.days.includes(iso));
