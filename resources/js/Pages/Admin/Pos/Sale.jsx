import { SegmentedControl } from '@/Components/Admin/ui';
import Modal from '@/Components/Modal';
import DiscountInput from '@/Components/Pos/DiscountInput';
import ItemPicker from '@/Components/Pos/ItemPicker';
import { discountFor, serviceChargeFor, toAmount } from '@/Components/Pos/money';
import PaymentRows, { newPayment } from '@/Components/Pos/PaymentRows';
import RoomBooking from '@/Components/Pos/RoomBooking';
import Field from '@/Components/Site/Field';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatDate, formatLKR } from '@/lib/format';
import { Link, router, usePage } from '@inertiajs/react';
import axios from 'axios';
import { BedDouble, Banknote, ChevronUp, Minus, Pencil, Plus, RotateCcw, ShoppingCart, Trash2, UserPlus, UtensilsCrossed, X } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

const TABS = [
    { value: 'food', label: 'Food', icon: UtensilsCrossed },
    { value: 'booking', label: 'Booking', icon: BedDouble },
];
const initialTab = () => (typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('tab') === 'booking' ? 'booking' : 'food');

// The order survives a reload or a wander to another page, until it is billed.
// A cart line is { id, name, price (menu), quantity, customPrice (this order only, or null) }.
const STORAGE_KEY = 'pos-cart';
const emptyOrder = { cart: [], customerId: '', discount: { type: 'amount', value: '' }, notes: '' };
const loadOrder = () => {
    try {
        return { ...emptyOrder, ...JSON.parse(sessionStorage.getItem(STORAGE_KEY) || '{}') };
    } catch {
        return emptyOrder;
    }
};

export default function Sale({ categories, stays, customers: initialCustomers, methods, cottages, today }) {
    const { errors, auth, settings } = usePage().props;
    const [tab, setTabState] = useState(initialTab);
    const [sheet, setSheet] = useState(false); // the order panel on phones
    const [order, setOrder] = useState(loadOrder);
    const [customers, setCustomers] = useState(initialCustomers);
    const [modal, setModal] = useState(null); // 'pay' | 'room' | 'customer'
    const [payments, setPayments] = useState([]);
    const [stayId, setStayId] = useState('');
    const [processing, setProcessing] = useState(false);

    const { cart, customerId, discount, notes } = order;
    const update = (patch) => setOrder((o) => ({ ...o, ...patch }));

    useEffect(() => {
        sessionStorage.setItem(STORAGE_KEY, JSON.stringify(order));
    }, [order]);

    // Drop lines whose item has been removed or hidden since the order was started.
    useEffect(() => {
        const prices = new Map(categories.flatMap((c) => c.items).map((i) => [i.id, i]));
        setOrder((o) => ({
            ...o,
            cart: o.cart
                .filter((l) => prices.has(l.id))
                .map((l) => {
                    const price = prices.get(l.id).price;
                    return { ...l, name: prices.get(l.id).name, price, customPrice: l.customPrice === price ? null : (l.customPrice ?? null) };
                }),
        }));
    }, [categories]);

    // Keep the tab in the address so a reload, or a link from elsewhere, opens the same one.
    const setTab = (value) => {
        setTabState(value);
        const url = new URL(window.location.href);
        if (value === 'booking') url.searchParams.set('tab', 'booking');
        else url.searchParams.delete('tab');
        window.history.replaceState(window.history.state, '', url);
    };

    const quantities = useMemo(() => Object.fromEntries(cart.map((l) => [l.id, l.quantity])), [cart]);
    const itemCount = cart.reduce((t, l) => t + l.quantity, 0);
    const subtotal = cart.reduce((t, l) => t + unitPrice(l) * l.quantity, 0);
    const discountAmount = discountFor(subtotal, discount.type, discount.value);
    const serviceChargeRate = Number(settings?.service_charge_percent) || 0;
    const serviceCharge = serviceChargeFor(subtotal - discountAmount, serviceChargeRate);
    const total = subtotal - discountAmount + serviceCharge;

    const add = (item) =>
        update({
            cart: cart.some((l) => l.id === item.id)
                ? cart.map((l) => (l.id === item.id ? { ...l, quantity: l.quantity + 1 } : l))
                : [...cart, { id: item.id, name: item.name, price: item.price, customPrice: null, quantity: 1 }],
        });
    // The price for this order only; back to null when it matches the menu again.
    const setPrice = (id, value) =>
        update({ cart: cart.map((l) => (l.id === id ? { ...l, customPrice: value === null || value === l.price ? null : value } : l)) });
    const setQty = (id, quantity) =>
        update({ cart: quantity <= 0 ? cart.filter((l) => l.id !== id) : cart.map((l) => (l.id === id ? { ...l, quantity } : l)) });
    const clear = () => setOrder(emptyOrder);

    const openPay = () => {
        setPayments([newPayment(total)]);
        setModal('pay');
    };

    const submit = (mode) => {
        router.post(
            route('admin.pos.sale.store'),
            {
                mode,
                cart: cart.map(({ id, quantity, customPrice }) => ({ id, quantity, price: customPrice ?? null })),
                pos_customer_id: customerId || null,
                discount_type: toAmount(discount.value) > 0 ? discount.type : null,
                discount_value: toAmount(discount.value),
                notes: notes || null,
                booking_id: mode === 'room' ? stayId : null,
                payments:
                    mode === 'pay'
                        ? payments.map((p) => ({
                              method: p.method,
                              amount: toAmount(p.amount),
                              tendered: p.tendered ? toAmount(p.tendered) : null,
                              reference: p.reference || null,
                          }))
                        : [],
            },
            {
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => {
                    sessionStorage.removeItem(STORAGE_KEY);
                },
            },
        );
    };

    const paidSum = payments.reduce((t, p) => t + toAmount(p.amount), 0);
    const cashShort = payments.some((p) => p.method === 'cash' && p.tendered && toAmount(p.tendered) < toAmount(p.amount));

    return (
        <AdminLayout
            title="New sale"
            actions={
                <Link href={route('admin.pos.bills.index')} className="hidden text-sm font-medium text-forest-700 hover:underline sm:inline">
                    Recent bills
                </Link>
            }
        >
            <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
                <SegmentedControl label="Sale type" size="lg" options={TABS} value={tab} onChange={setTab} />
                {tab === 'food' && itemCount > 0 && (
                    <p className="hidden text-sm text-stone-500 lg:block">
                        {itemCount} {itemCount === 1 ? 'item' : 'items'} in the order
                    </p>
                )}
            </div>

            {tab === 'booking' ? (
                <RoomBooking cottages={cottages} today={today} customers={customers} />
            ) : (
            <div className="grid gap-6 pb-24 lg:grid-cols-[1fr_380px] lg:pb-0">
                <section>
                    {categories.length === 0 || categories.every((c) => c.items.length === 0) ? (
                        <div className="admin-panel p-8 text-center text-sm text-stone-600">
                            No items to sell yet.{' '}
                            {auth.user?.is_admin ? (
                                <Link href={route('admin.pos.items.create')} className="font-medium text-forest-700 hover:underline">
                                    Add items and prices
                                </Link>
                            ) : (
                                'Ask an admin to add items and prices.'
                            )}
                        </div>
                    ) : (
                        <ItemPicker categories={categories} onPick={add} quantities={quantities} />
                    )}
                </section>

                {/* Phones: the order is a bottom sheet behind a summary bar, so the items stay in reach. */}
                {sheet && <div className="fixed inset-0 z-40 bg-black/40 lg:hidden" onClick={() => setSheet(false)} aria-hidden="true" />}
                <aside
                    className={`fixed inset-x-0 bottom-0 z-50 transition-transform duration-300 ease-smooth lg:sticky lg:top-24 lg:z-auto lg:translate-y-0 lg:self-start lg:transition-none ${
                        sheet ? 'translate-y-0' : 'translate-y-full'
                    }`}
                >
                    <div className="flex max-h-[88vh] flex-col rounded-t-2xl bg-white shadow-2xl ring-1 ring-stone-200 lg:max-h-[calc(100vh-7.5rem)] lg:rounded-xl lg:shadow-sm">
                        <div className="flex items-center justify-between border-b border-stone-200 px-4 py-3">
                            <h2 className="flex items-center gap-2 font-semibold text-stone-900">
                                <ShoppingCart className="h-4 w-4" /> Order
                                {itemCount > 0 && <span className="rounded-full bg-forest-100 px-2 py-0.5 text-xs font-bold text-forest-800">{itemCount}</span>}
                            </h2>
                            <div className="flex items-center gap-3">
                                {cart.length > 0 && (
                                    <button
                                        type="button"
                                        onClick={() => window.confirm('Clear this order?') && clear()}
                                        className="text-sm font-medium text-red-600 hover:underline"
                                    >
                                        Clear
                                    </button>
                                )}
                                <button type="button" onClick={() => setSheet(false)} className="rounded-md p-1 hover:bg-stone-100 lg:hidden" aria-label="Close order">
                                    <X className="h-5 w-5" />
                                </button>
                            </div>
                        </div>

                        <div className="space-y-2 border-b border-stone-200 px-4 py-3">
                            <div className="flex gap-2">
                                <select className="input" value={customerId} onChange={(e) => update({ customerId: e.target.value })} aria-label="Customer">
                                    <option value="">Walk-in customer</option>
                                    {customers.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.name}
                                            {c.phone ? ` · ${c.phone}` : ''}
                                        </option>
                                    ))}
                                </select>
                                <button
                                    type="button"
                                    onClick={() => setModal('customer')}
                                    className="shrink-0 rounded-lg border border-stone-300 px-3 text-forest-700 hover:bg-stone-50"
                                    aria-label="New customer"
                                    title="New customer"
                                >
                                    <UserPlus className="h-4 w-4" />
                                </button>
                            </div>
                        </div>

                        <ul className="min-h-[96px] flex-1 divide-y divide-stone-100 overflow-y-auto">
                            {cart.map((line) => (
                                <li key={line.id} className="flex items-center gap-2 px-4 py-2.5">
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate text-sm font-medium text-stone-900">{line.name}</p>
                                        <LinePrice line={line} onChange={(value) => setPrice(line.id, value)} />
                                    </div>
                                    <div className="flex items-center gap-1">
                                        <button
                                            type="button"
                                            onClick={() => setQty(line.id, line.quantity - 1)}
                                            className="rounded-md p-1.5 hover:bg-stone-100"
                                            aria-label="One less"
                                        >
                                            {line.quantity === 1 ? <Trash2 className="h-4 w-4 text-red-600" /> : <Minus className="h-4 w-4" />}
                                        </button>
                                        <input
                                            className="w-12 rounded-md border-stone-300 px-1 py-1 text-center text-sm"
                                            inputMode="numeric"
                                            value={line.quantity}
                                            onChange={(e) => setQty(line.id, Math.min(999, toAmount(e.target.value)))}
                                            aria-label={`Quantity of ${line.name}`}
                                        />
                                        <button
                                            type="button"
                                            onClick={() => setQty(line.id, line.quantity + 1)}
                                            className="rounded-md p-1.5 hover:bg-stone-100"
                                            aria-label="One more"
                                        >
                                            <Plus className="h-4 w-4" />
                                        </button>
                                    </div>
                                    <p className="w-24 text-right text-sm font-semibold tabular-nums">{formatLKR(unitPrice(line) * line.quantity)}</p>
                                </li>
                            ))}
                            {cart.length === 0 && <li className="px-4 py-10 text-center text-sm text-stone-500">Tap items to add them to the order.</li>}
                        </ul>

                        <div className="space-y-3 border-t border-stone-200 bg-stone-50/60 px-4 py-3 lg:rounded-b-xl">
                            <Field label="Discount" error={errors.discount_value}>
                                <DiscountInput type={discount.type} value={discount.value} onChange={(d) => update({ discount: d })} />
                            </Field>
                            <input
                                className="input"
                                placeholder="Note (table, special request…)"
                                value={notes}
                                onChange={(e) => update({ notes: e.target.value })}
                                aria-label="Note"
                            />

                            <dl className="space-y-1 text-sm">
                                <div className="flex justify-between text-stone-600">
                                    <dt>Subtotal</dt>
                                    <dd>{formatLKR(subtotal)}</dd>
                                </div>
                                {discountAmount > 0 && (
                                    <div className="flex justify-between text-stone-600">
                                        <dt>Discount</dt>
                                        <dd>− {formatLKR(discountAmount)}</dd>
                                    </div>
                                )}
                                {serviceCharge > 0 && (
                                    <div className="flex justify-between text-stone-600">
                                        <dt>Service charge ({serviceChargeRate}%)</dt>
                                        <dd>{formatLKR(serviceCharge)}</dd>
                                    </div>
                                )}
                                <div className="flex justify-between border-t border-stone-200 pt-2 text-xl font-bold tabular-nums text-stone-900">
                                    <dt>Total</dt>
                                    <dd>{formatLKR(total)}</dd>
                                </div>
                            </dl>
                            {errors.cart && <p className="text-sm text-red-600">{errors.cart}</p>}
                            {Object.keys(errors).some((k) => k.startsWith('cart.')) && (
                                <p className="text-sm text-red-600">Check the prices and quantities in the order.</p>
                            )}

                            <div className="grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    disabled={!cart.length || stays.length === 0}
                                    onClick={() => {
                                        setStayId(stays.length === 1 ? String(stays[0].id) : '');
                                        setModal('room');
                                    }}
                                    className="btn-outline px-3 py-3"
                                    title={stays.length === 0 ? 'No guests are checked in' : undefined}
                                >
                                    <BedDouble className="h-4 w-4" /> To room
                                </button>
                                <button type="button" disabled={!cart.length} onClick={openPay} className="btn-primary px-3 py-3">
                                    <Banknote className="h-4 w-4" /> Pay
                                </button>
                            </div>
                        </div>
                    </div>
                </aside>
            </div>
            )}

            {tab === 'food' && !sheet && (
                <button
                    type="button"
                    onClick={() => setSheet(true)}
                    className="fixed inset-x-3 bottom-3 z-30 flex items-center gap-3 rounded-2xl bg-forest-800 px-4 py-3 text-left text-white shadow-xl lg:hidden"
                >
                    <ShoppingCart className="h-5 w-5" />
                    <span className="flex-1 text-sm font-medium">
                        {itemCount ? `${itemCount} ${itemCount === 1 ? 'item' : 'items'}` : 'Order is empty'}
                    </span>
                    <span className="text-lg font-bold tabular-nums">{formatLKR(total)}</span>
                    <ChevronUp className="h-5 w-5" />
                </button>
            )}

            <Modal show={modal === 'pay'} onClose={() => !processing && setModal(null)} maxWidth="lg">
                <div className="p-6">
                    <div className="flex items-center justify-between">
                        <h2 className="text-lg font-semibold">Take payment</h2>
                        <button type="button" onClick={() => setModal(null)} className="rounded-md p-1 hover:bg-stone-100" aria-label="Close">
                            <X className="h-5 w-5" />
                        </button>
                    </div>
                    <p className="mt-1 text-2xl font-bold text-forest-800">{formatLKR(total)}</p>
                    <div className="mt-4">
                        <PaymentRows rows={payments} onChange={setPayments} due={total} methods={methods} error={errors.payments} />
                    </div>
                    <button
                        type="button"
                        onClick={() => submit('pay')}
                        disabled={processing || paidSum !== total || cashShort}
                        className="btn-primary mt-5 w-full py-3 text-base"
                    >
                        {processing ? 'Saving…' : `Complete sale · ${formatLKR(total)}`}
                    </button>
                </div>
            </Modal>

            <Modal show={modal === 'room'} onClose={() => !processing && setModal(null)} maxWidth="lg">
                <div className="p-6">
                    <h2 className="text-lg font-semibold">Charge {formatLKR(total)} to a room</h2>
                    <p className="mt-1 text-sm text-stone-500">The guest pays it with the room bill at checkout.</p>
                    <ul className="mt-4 max-h-80 space-y-2 overflow-y-auto">
                        {stays.map((s) => (
                            <li key={s.id}>
                                <label
                                    className={`flex cursor-pointer items-center gap-3 rounded-lg border p-3 ${
                                        String(s.id) === stayId ? 'border-forest-600 bg-forest-50' : 'border-stone-200 hover:bg-stone-50'
                                    }`}
                                >
                                    <input
                                        type="radio"
                                        name="stay"
                                        className="text-forest-700"
                                        checked={String(s.id) === stayId}
                                        onChange={() => setStayId(String(s.id))}
                                    />
                                    <span className="min-w-0 flex-1">
                                        <span className="block font-medium text-stone-900">{s.name}</span>
                                        <span className="block text-xs text-stone-500">
                                            {s.cottage} · {s.reference} · leaves {formatDate(s.check_out, { day: 'numeric', month: 'short' })}
                                        </span>
                                    </span>
                                </label>
                            </li>
                        ))}
                    </ul>
                    {errors.booking_id && <p className="mt-2 text-sm text-red-600">{errors.booking_id}</p>}
                    <div className="mt-5 flex justify-end gap-2">
                        <button type="button" onClick={() => setModal(null)} className="btn-secondary">
                            Cancel
                        </button>
                        <button type="button" disabled={!stayId || processing} onClick={() => submit('room')} className="btn-primary">
                            {processing ? 'Saving…' : 'Charge to room'}
                        </button>
                    </div>
                </div>
            </Modal>

            <QuickCustomer
                show={modal === 'customer'}
                onClose={() => setModal(null)}
                onCreated={(c) => {
                    setCustomers((list) => [...list, c].sort((a, b) => a.name.localeCompare(b.name)));
                    update({ customerId: String(c.id) });
                    setModal(null);
                }}
            />
        </AdminLayout>
    );
}

const unitPrice = (line) => line.customPrice ?? line.price;

/**
 * A cart line's price. Tap it to set another price for this order only (a special rate, a
 * half portion, on the house); the menu price is unchanged and stays on the bill for the record.
 */
function LinePrice({ line, onChange }) {
    const [editing, setEditing] = useState(false);
    const [draft, setDraft] = useState('');
    const changed = line.customPrice != null;

    const start = () => {
        setDraft(String(unitPrice(line)));
        setEditing(true);
    };
    const commit = () => {
        setEditing(false);
        if (draft.trim() === '') return;
        onChange(Math.min(10000000, toAmount(draft)));
    };

    if (editing) {
        return (
            <input
                className="mt-0.5 w-28 rounded-md border-forest-500 px-2 py-0.5 text-sm tabular-nums focus:border-forest-600 focus:ring-forest-600"
                inputMode="numeric"
                autoFocus
                value={draft}
                onChange={(e) => setDraft(e.target.value.replace(/[^\d]/g, ''))}
                onFocus={(e) => e.target.select()}
                onBlur={commit}
                onKeyDown={(e) => {
                    if (e.key === 'Enter') e.currentTarget.blur();
                    if (e.key === 'Escape') setEditing(false);
                }}
                aria-label={`Price of ${line.name}`}
            />
        );
    }

    return (
        <p className="flex items-center gap-1.5 text-xs">
            <button
                type="button"
                onClick={start}
                className={`inline-flex items-center gap-1 rounded px-1 -mx-1 hover:bg-stone-100 ${changed ? 'font-semibold text-amber-700' : 'text-stone-500'}`}
                title="Change the price for this order"
            >
                {formatLKR(unitPrice(line))}
                <Pencil className="h-3 w-3" />
            </button>
            {changed && (
                <>
                    <span className="text-stone-400 line-through">{formatLKR(line.price)}</span>
                    <button
                        type="button"
                        onClick={() => onChange(null)}
                        className="rounded p-0.5 text-stone-500 hover:bg-stone-100"
                        aria-label="Back to the menu price"
                        title="Back to the menu price"
                    >
                        <RotateCcw className="h-3 w-3" />
                    </button>
                </>
            )}
        </p>
    );
}

/** Adds a customer without leaving the till, so the order isn't lost. */
function QuickCustomer({ show, onClose, onCreated }) {
    const [data, setData] = useState({ name: '', phone: '', email: '' });
    const [errors, setErrors] = useState({});
    const [saving, setSaving] = useState(false);

    const save = async (e) => {
        e.preventDefault();
        setSaving(true);
        setErrors({});
        try {
            const res = await axios.post(route('admin.pos.customers.store'), data, { headers: { Accept: 'application/json' } });
            setData({ name: '', phone: '', email: '' });
            onCreated(res.data);
        } catch (err) {
            const errs = err.response?.data?.errors ?? { name: 'Could not save the customer. Try again.' };
            setErrors(Object.fromEntries(Object.entries(errs).map(([k, v]) => [k, [].concat(v)[0]])));
        } finally {
            setSaving(false);
        }
    };

    return (
        <Modal show={show} onClose={onClose} maxWidth="md">
            <form onSubmit={save} className="space-y-4 p-6">
                <h2 className="text-lg font-semibold">New customer</h2>
                <Field label="Name *" error={errors.name}>
                    <input className="input" value={data.name} onChange={(e) => setData({ ...data, name: e.target.value })} autoFocus />
                </Field>
                <Field label="Phone" error={errors.phone}>
                    <input className="input" value={data.phone} onChange={(e) => setData({ ...data, phone: e.target.value })} />
                </Field>
                <Field label="Email" error={errors.email}>
                    <input className="input" type="email" value={data.email} onChange={(e) => setData({ ...data, email: e.target.value })} />
                </Field>
                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onClose} className="btn-secondary">
                        Cancel
                    </button>
                    <button type="submit" disabled={saving} className="btn-primary">
                        {saving ? 'Saving…' : 'Add customer'}
                    </button>
                </div>
            </form>
        </Modal>
    );
}
