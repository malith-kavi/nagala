/** Same rule as Bill::discountFor() on the server, so the till shows what the bill will say. */
export const discountFor = (subtotal, type, value) => {
    const v = Math.max(0, Math.floor(Number(value) || 0));
    if (type === 'percent') return Math.round((subtotal * Math.min(v, 100)) / 100);
    if (type === 'amount') return Math.min(v, subtotal);
    return 0;
};

/** Whole rupees from a text box: digits only. */
export const toAmount = (value) => {
    const n = parseInt(String(value ?? '').replace(/[^\d]/g, ''), 10);
    return Number.isFinite(n) ? n : 0;
};
