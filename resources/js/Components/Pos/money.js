/**
 * Same rule as Bill::discountFor() on the server, so the till shows what the bill will say.
 * A bill's discount is taken from the amount with the service charge already in it.
 */
export const discountFor = (amount, type, value) => {
    const v = Math.max(0, Math.floor(Number(value) || 0));
    if (type === 'percent') return Math.round((amount * Math.min(v, 100)) / 100);
    if (type === 'amount') return Math.min(v, amount);
    return 0;
};

/** Same rule as Bill::serviceChargeFor(): a percentage of the food, before any discount. */
export const serviceChargeFor = (amount, rate) => {
    const r = Math.min(100, Math.max(0, Math.floor(Number(rate) || 0)));
    return amount > 0 && r > 0 ? Math.round((amount * r) / 100) : 0;
};

/** Whole rupees from a text box: digits only. */
export const toAmount = (value) => {
    const n = parseInt(String(value ?? '').replace(/[^\d]/g, ''), 10);
    return Number.isFinite(n) ? n : 0;
};
