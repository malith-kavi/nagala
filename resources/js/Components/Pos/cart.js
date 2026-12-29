/*
 * Order lines shared by New sale and the room bill's "Add to room bill":
 *   menu item  { key: '<id>', id, name, price (menu), customPrice (this order only, or null), quantity }
 *   manual     { key: 'm…', id: null, name, price, customPrice: null, quantity, manual: true }
 */

/** What the line sells at: the price set for this order, or the menu price. */
export const unitPrice = (line) => line.customPrice ?? line.price;

export const cartTotal = (cart) => cart.reduce((t, l) => t + unitPrice(l) * l.quantity, 0);

/** A menu item tapped once more: one more of the same line, or a new line. */
export const addItem = (cart, item) =>
    cart.some((l) => l.key === String(item.id))
        ? cart.map((l) => (l.key === String(item.id) ? { ...l, quantity: l.quantity + 1 } : l))
        : [...cart, { key: String(item.id), id: item.id, name: item.name, price: item.price, customPrice: null, quantity: 1 }];

/** A line with a name and price typed in, for something that isn't on the menu. */
export const manualLine = ({ name, price, quantity }) => ({
    key: `m${Date.now()}${Math.random().toString(36).slice(2, 6)}`,
    id: null,
    name,
    price,
    customPrice: null,
    quantity,
    manual: true,
});

/** The price for this order only; back to null when it matches the menu again. A manual line's price is its own. */
export const setLinePrice = (cart, key, value) =>
    cart.map((l) => {
        if (l.key !== key) return l;
        if (l.manual) return value === null ? l : { ...l, price: value };
        return { ...l, customPrice: value === null || value === l.price ? null : value };
    });

export const setLineQty = (cart, key, quantity) =>
    quantity <= 0 ? cart.filter((l) => l.key !== key) : cart.map((l) => (l.key === key ? { ...l, quantity } : l));

/** Item counts by menu item, for the bubbles on the item grid. */
export const quantitiesOf = (cart) =>
    cart.reduce((q, l) => (l.manual ? q : { ...q, [l.id]: (q[l.id] ?? 0) + l.quantity }), {});

/** The cart as the server takes it. */
export const cartPayload = (cart) =>
    cart.map((l) => (l.manual ? { name: l.name, price: l.price, quantity: l.quantity } : { id: l.id, quantity: l.quantity, price: l.customPrice ?? null }));
