import SourceBadge from '@/Components/Admin/SourceBadge';
import StatusBadge from '@/Components/Admin/StatusBadge';
import Modal from '@/Components/Modal';
import DiscountInput from '@/Components/Pos/DiscountInput';
import InvoiceModal from '@/Components/Pos/InvoiceModal';
import ItemPicker from '@/Components/Pos/ItemPicker';
import { toAmount } from '@/Components/Pos/money';
import PaymentRows, { newPayment } from '@/Components/Pos/PaymentRows';
import PrintButton from '@/Components/Pos/PrintButton';
import { autoPrintEnabled, PRINT_FAILED, printThermal, usePrintRequest } from '@/Components/Pos/thermalPrint';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatDate, formatLKR } from '@/lib/format';
import { Link, router, usePage } from '@inertiajs/react';
import { Banknote, FileText, LogOut, Minus, Plus, Trash2, X } from 'lucide-react';
import { useState } from 'react';

export default function Folio({ booking, folio, chargedBills, categories, methods }) {
    const { errors } = usePage().props;
    const open = folio.status === 'open';
    const [modal, setModal] = useState(null); // 'items' | 'pay' | 'invoice'
    const [cart, setCart] = useState([]);
    const [payments, setPayments] = useState([]);
    const [discount, setDiscount] = useState({ type: folio.discount_type || 'amount', value: folio.discount_value ? String(folio.discount_value) : '' });
    const [processing, setProcessing] = useState(false);

    // Checkout comes back here with ?print=1: the closed room bill goes to the thermal printer.
    usePrintRequest(() => {
        if (!autoPrintEnabled()) return;
        printThermal(route('admin.pos.folio.print', booking.id)).then((ok) => ok || window.alert(PRINT_FAILED));
    });

    const opts = (onSuccess) => ({
        preserveScroll: true,
        onStart: () => setProcessing(true),
        onFinish: () => setProcessing(false),
        onSuccess,
    });
    // Adding items, payments and discounts only change the bill, so only the bill comes back: the
    // menu, settings and counts stay as they are, which keeps each save quick on a slow connection.
    const BILL_ONLY = ['folio', 'chargedBills', 'flash', 'errors'];
    const billOpts = (onSuccess) => ({ ...opts(onSuccess), only: BILL_ONLY });

    const addToCart = (item) =>
        setCart((c) =>
            c.some((l) => l.id === item.id) ? c.map((l) => (l.id === item.id ? { ...l, quantity: l.quantity + 1 } : l)) : [...c, { ...item, quantity: 1 }],
        );
    const setQty = (id, q) => setCart((c) => (q <= 0 ? c.filter((l) => l.id !== id) : c.map((l) => (l.id === id ? { ...l, quantity: q } : l))));

    const saveItems = () =>
        router.post(
            route('admin.pos.folio.items.store', booking.id),
            { cart: cart.map(({ id, quantity }) => ({ id, quantity })) },
            billOpts(() => {
                setCart([]);
                setModal(null);
            }),
        );

    const savePayments = () =>
        router.post(
            route('admin.pos.folio.payments.store', booking.id),
            {
                payments: payments.map((p) => ({
                    method: p.method,
                    amount: toAmount(p.amount),
                    tendered: p.tendered ? toAmount(p.tendered) : null,
                    reference: p.reference || null,
                })),
            },
            billOpts(() => setModal(null)),
        );

    const saveDiscount = () =>
        router.patch(
            route('admin.pos.folio.discount', booking.id),
            { discount_type: toAmount(discount.value) > 0 ? discount.type : null, discount_value: toAmount(discount.value) },
            billOpts(),
        );

    const checkOut = () => window.confirm(`Check out ${booking.name}?`) && router.post(route('admin.pos.stays.check-out', booking.id), {}, opts());

    const paySum = payments.reduce((t, p) => t + toAmount(p.amount), 0);
    const cartTotal = cart.reduce((t, l) => t + l.price * l.quantity, 0);

    return (
        <AdminLayout
            title={`Room bill · ${booking.name}`}
            actions={
                <>
                    <button
                        type="button"
                        onClick={() => setModal('invoice')}
                        className="btn border border-stone-300 bg-white px-4 py-2 text-stone-700 hover:bg-stone-50"
                    >
                        <FileText className="h-4 w-4" /> A4 invoice
                    </button>
                    <PrintButton href={route('admin.pos.folio.print', booking.id)} label="Print bill" />
                </>
            }
        >
            <div className="grid max-w-6xl gap-6 lg:grid-cols-[1fr_340px]">
                <section className="admin-panel">
                    <header className="flex items-center justify-between border-b border-stone-200 px-5 py-3">
                        <h2 className="font-mono font-semibold">{folio.number}</h2>
                        <StatusBadge status={folio.status} />
                    </header>

                    <table className="w-full text-sm">
                        <tbody className="divide-y divide-stone-100">
                            {folio.items
                                .filter((l) => l.kind === 'room')
                                .map((l) => (
                                    <tr key={l.id}>
                                        <td className="px-5 py-3 font-medium">{l.description}</td>
                                        <td className="px-5 py-3 text-right">{formatLKR(l.line_total)}</td>
                                        <td className="w-10" />
                                    </tr>
                                ))}
                            {chargedBills.map((b) => (
                                <tr key={`b${b.id}`}>
                                    <td className="px-5 py-3">
                                        <Link href={route('admin.pos.bills.show', b.id)} className="font-medium text-forest-700 hover:underline">
                                            Restaurant {b.number}
                                        </Link>
                                        <span className="ml-2 text-xs text-stone-500">{formatDate(b.created_at, { day: 'numeric', month: 'short' })}</span>
                                        <p className="text-xs text-stone-500">{b.items.map((i) => `${i.quantity}× ${i.description}`).join(', ')}</p>
                                    </td>
                                    <td className="px-5 py-3 text-right">{formatLKR(b.total)}</td>
                                    <td />
                                </tr>
                            ))}
                            {folio.items
                                .filter((l) => l.kind !== 'room')
                                .map((l) => (
                                    <tr key={l.id}>
                                        <td className="px-5 py-3">
                                            {l.description} <span className="text-stone-500">× {l.quantity}</span>
                                        </td>
                                        <td className="px-5 py-3 text-right">{formatLKR(l.line_total)}</td>
                                        <td className="pr-3 text-right">
                                            {open && (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        window.confirm(`Remove ${l.description}?`) &&
                                                        router.delete(route('admin.pos.folio.items.destroy', [booking.id, l.id]), { preserveScroll: true, only: BILL_ONLY })
                                                    }
                                                    className="rounded-md p-1.5 text-red-600 hover:bg-red-50"
                                                    aria-label={`Remove ${l.description}`}
                                                >
                                                    <Trash2 className="h-4 w-4" />
                                                </button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                        </tbody>
                    </table>

                    {open && (
                        <div className="border-t border-stone-100 px-5 py-3">
                            <button
                                type="button"
                                onClick={() => setModal('items')}
                                className="inline-flex items-center gap-1 text-sm font-medium text-forest-700 hover:underline"
                            >
                                <Plus className="h-4 w-4" /> Add extras (laundry, tours, drinks…)
                            </button>
                        </div>
                    )}

                    <div className="space-y-3 border-t border-stone-200 px-5 py-4">
                        {open && (
                            <div className="flex flex-wrap items-end gap-2">
                                <div className="w-64">
                                    <span className="label">Discount</span>
                                    <DiscountInput type={discount.type} value={discount.value} onChange={setDiscount} />
                                </div>
                                <button
                                    type="button"
                                    disabled={processing}
                                    onClick={saveDiscount}
                                    className="btn border border-stone-300 bg-white px-4 text-stone-700 hover:bg-stone-50"
                                >
                                    Apply
                                </button>
                                {errors.discount_value && <p className="w-full text-sm text-red-600">{errors.discount_value}</p>}
                            </div>
                        )}
                        <dl className="ml-auto max-w-xs space-y-1 text-sm">
                            <Total label="Subtotal" value={folio.subtotal} />
                            {folio.discount_amount > 0 && <Total label="Discount" value={-folio.discount_amount} />}
                            {folio.service_charge_amount > 0 && (
                                <Total label={`Service charge (${folio.service_charge_rate}%)`} value={folio.service_charge_amount} />
                            )}
                            <Total label="Total" value={folio.total} bold />
                            <Total label="Paid" value={-folio.paid_amount} />
                            <Total label="Balance" value={folio.balance} bold />
                        </dl>
                    </div>
                </section>

                <div className="space-y-6">
                    <section className="admin-panel p-5">
                        <div className="flex items-center justify-between">
                            <h3 className="font-semibold text-stone-900">{booking.name}</h3>
                            <StatusBadge status={booking.status} />
                        </div>
                        <dl className="mt-3 space-y-1 text-sm text-stone-600">
                            <p>
                                {booking.cottage?.name}
                                {booking.package ? ` · ${booking.package.name}` : ''}
                            </p>
                            <p>
                                {formatDate(booking.check_in)} – {formatDate(booking.check_out)} ({booking.nights} {booking.nights === 1 ? 'night' : 'nights'})
                            </p>
                            <p>{booking.phone}</p>
                            <p className="flex flex-wrap items-center gap-2">
                                <Link href={route('admin.bookings.show', booking.id)} className="font-mono text-forest-700 hover:underline">
                                    {booking.reference}
                                </Link>
                                <SourceBadge source={booking.source} />
                                {booking.external_reference && <span className="font-mono text-xs text-stone-500">BDC {booking.external_reference}</span>}
                            </p>
                        </dl>
                        {errors.booking && <p className="mt-3 rounded-lg bg-red-50 p-3 text-sm text-red-700">{errors.booking}</p>}
                        {open && (
                            <div className="mt-4 space-y-2">
                                <button
                                    type="button"
                                    disabled={folio.balance === 0}
                                    onClick={() => {
                                        setPayments([newPayment(folio.balance)]);
                                        setModal('pay');
                                    }}
                                    className="btn-primary w-full"
                                >
                                    <Banknote className="h-4 w-4" /> Receive payment
                                </button>
                                <button
                                    type="button"
                                    disabled={folio.balance > 0 || processing || booking.status !== 'checked_in'}
                                    onClick={checkOut}
                                    className="btn w-full bg-gold-500 text-forest-950 hover:bg-gold-600"
                                    title={folio.balance > 0 ? 'Collect the balance first' : undefined}
                                >
                                    <LogOut className="h-4 w-4" /> Check out
                                </button>
                                {folio.balance > 0 && (
                                    <p className="text-center text-xs text-stone-500">Collect the balance of {formatLKR(folio.balance)} to check out.</p>
                                )}
                            </div>
                        )}
                    </section>

                    <section className="admin-panel p-5">
                        <h3 className="font-semibold text-stone-900">Payments</h3>
                        <ul className="mt-3 divide-y divide-stone-100 text-sm">
                            {folio.payments.map((p) => (
                                <li key={p.id} className="flex justify-between gap-3 py-2">
                                    <span>
                                        {methods[p.method] ?? p.method}
                                        <span className="block text-xs text-stone-500">
                                            {formatDate(p.created_at, { day: 'numeric', month: 'short' })}
                                            {p.user ? ` · ${p.user.name}` : ''}
                                            {p.reference ? ` · ${p.reference}` : ''}
                                        </span>
                                    </span>
                                    <span className="font-medium">{formatLKR(p.amount)}</span>
                                </li>
                            ))}
                            {folio.payments.length === 0 && <li className="py-2 text-stone-500">Nothing paid yet.</li>}
                        </ul>
                    </section>
                </div>
            </div>

            <InvoiceModal
                show={modal === 'invoice'}
                onClose={() => setModal(null)}
                booking={booking}
                folio={folio}
                chargedBills={chargedBills}
                methods={methods}
            />

            <Modal show={modal === 'pay'} onClose={() => !processing && setModal(null)} maxWidth="lg">
                <div className="p-6">
                    <div className="flex items-center justify-between">
                        <h2 className="text-lg font-semibold">Receive payment</h2>
                        <button type="button" onClick={() => setModal(null)} className="rounded-md p-1 hover:bg-stone-100" aria-label="Close">
                            <X className="h-5 w-5" />
                        </button>
                    </div>
                    <p className="mt-1 text-sm text-stone-500">Balance {formatLKR(folio.balance)}. Take the whole balance, or part of it as an advance.</p>
                    <div className="mt-4">
                        <PaymentRows rows={payments} onChange={setPayments} due={folio.balance} methods={methods} exact={false} error={errors.payments} />
                    </div>
                    <button
                        type="button"
                        disabled={processing || paySum <= 0 || paySum > folio.balance}
                        onClick={savePayments}
                        className="btn-primary mt-5 w-full py-3"
                    >
                        {processing ? 'Saving…' : `Receive ${formatLKR(paySum)}`}
                    </button>
                </div>
            </Modal>

            <Modal show={modal === 'items'} onClose={() => !processing && setModal(null)} maxWidth="2xl">
                <div className="p-6">
                    <h2 className="text-lg font-semibold">Add to room bill</h2>
                    <div className="mt-4 max-h-[50vh] overflow-y-auto">
                        <ItemPicker categories={categories} onPick={addToCart} compact />
                    </div>
                    {cart.length > 0 && (
                        <ul className="mt-4 divide-y divide-stone-100 rounded-lg border border-stone-200">
                            {cart.map((l) => (
                                <li key={l.id} className="flex items-center gap-2 px-3 py-2 text-sm">
                                    <span className="flex-1">{l.name}</span>
                                    <button
                                        type="button"
                                        onClick={() => setQty(l.id, l.quantity - 1)}
                                        className="rounded p-1 hover:bg-stone-100"
                                        aria-label="One less"
                                    >
                                        <Minus className="h-4 w-4" />
                                    </button>
                                    <span className="w-6 text-center">{l.quantity}</span>
                                    <button
                                        type="button"
                                        onClick={() => setQty(l.id, l.quantity + 1)}
                                        className="rounded p-1 hover:bg-stone-100"
                                        aria-label="One more"
                                    >
                                        <Plus className="h-4 w-4" />
                                    </button>
                                    <span className="w-24 text-right font-medium">{formatLKR(l.price * l.quantity)}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                    {errors.cart && <p className="mt-2 text-sm text-red-600">{errors.cart}</p>}
                    <div className="mt-5 flex justify-end gap-2">
                        <button type="button" onClick={() => setModal(null)} className="btn-secondary">
                            Cancel
                        </button>
                        <button type="button" disabled={!cart.length || processing} onClick={saveItems} className="btn-primary">
                            {processing ? 'Saving…' : `Add ${formatLKR(cartTotal)}`}
                        </button>
                    </div>
                </div>
            </Modal>
        </AdminLayout>
    );
}

function Total({ label, value, bold }) {
    return (
        <div className={`flex justify-between ${bold ? 'border-t border-stone-200 pt-1 text-base font-bold text-stone-900' : 'text-stone-600'}`}>
            <dt>{label}</dt>
            <dd>{value < 0 ? `− ${formatLKR(-value)}` : formatLKR(value)}</dd>
        </div>
    );
}
