import SourceBadge from '@/Components/Admin/SourceBadge';
import StatusBadge from '@/Components/Admin/StatusBadge';
import Modal from '@/Components/Modal';
import { addItem, cartPayload, cartTotal as totalOf, quantitiesOf, setLinePrice, setLineQty, unitPrice } from '@/Components/Pos/cart';
import { AdvanceModal } from '@/Components/Pos/CheckInModal';
import DiscountInput from '@/Components/Pos/DiscountInput';
import EditLineModal from '@/Components/Pos/EditLineModal';
import EditPaymentModal from '@/Components/Pos/EditPaymentModal';
import InvoiceModal from '@/Components/Pos/InvoiceModal';
import ItemPicker from '@/Components/Pos/ItemPicker';
import LinePrice from '@/Components/Pos/LinePrice';
import ManualItemForm from '@/Components/Pos/ManualItemForm';
import { toAmount } from '@/Components/Pos/money';
import PaymentRows, { newPayment } from '@/Components/Pos/PaymentRows';
import PdfButton from '@/Components/Pos/PdfButton';
import PrintButton from '@/Components/Pos/PrintButton';
import { autoPrintEnabled, PRINT_FAILED, printThermal, usePrintRequest } from '@/Components/Pos/thermalPrint';
import UsdRate, { Usd } from '@/Components/Pos/UsdRate';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatDate, formatLKR } from '@/lib/format';
import { Link, router, usePage } from '@inertiajs/react';
import { Banknote, BedDouble, FileText, HandCoins, LogOut, Minus, Pencil, Plus, UtensilsCrossed, X } from 'lucide-react';
import { useState } from 'react';

const shortDate = (value) => formatDate(value, { day: 'numeric', month: 'short' });

export default function Folio({ booking, folio, stays, advanceDue, chargedBills, summary, categories, methods }) {
    const { errors, posPrinting } = usePage().props;
    const open = folio.status === 'open';
    // A room bill opened early for an advance: the room charge goes on it at check-in.
    const beforeArrival = open && booking.status !== 'checked_in';
    const staying = open && !beforeArrival;
    const [modal, setModal] = useState(null); // 'items' | 'pay' | 'advance' | 'invoice'
    const [payMode, setPayMode] = useState('settle'); // 'settle' | 'advance', for the 'pay' modal
    const [editLine, setEditLine] = useState(null);
    const [editPayment, setEditPayment] = useState(null);
    const [cart, setCart] = useState([]);
    const [payments, setPayments] = useState([]);
    const [discount, setDiscount] = useState({
        type: folio.discount_type || 'amount',
        value: folio.discount_value ? String(folio.discount_value) : '',
    });
    const [processing, setProcessing] = useState(false);

    // Checkout comes back here with ?print=1: the closed room bill goes to the thermal printer.
    usePrintRequest(() => {
        if (!posPrinting || !autoPrintEnabled()) return;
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
    const BILL_ONLY = ['folio', 'stays', 'advanceDue', 'chargedBills', 'summary', 'flash', 'errors'];
    const billOpts = (onSuccess) => ({ ...opts(onSuccess), only: BILL_ONLY });

    const addToCart = (item) => setCart((c) => addItem(c, item));
    const addManual = (line) => setCart((c) => [...c, line]);
    const setQty = (key, q) => setCart((c) => setLineQty(c, key, q));
    const setPrice = (key, value) => setCart((c) => setLinePrice(c, key, value));

    const openPay = (mode) => {
        setPayMode(mode);
        setPayments([newPayment(mode === 'settle' ? folio.balance : 0)]);
        setModal('pay');
    };

    const saveItems = () =>
        router.post(
            route('admin.pos.folio.items.store', booking.id),
            { cart: cartPayload(cart) },
            billOpts(() => {
                setCart([]);
                setModal(null);
            }),
        );

    const savePayments = () =>
        router.post(
            route('admin.pos.folio.payments.store', booking.id),
            {
                advance: payMode === 'advance',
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
            {
                discount_type: toAmount(discount.value) > 0 ? discount.type : null,
                discount_value: toAmount(discount.value),
            },
            billOpts(),
        );

    const checkOut = () => window.confirm(`Check out ${booking.name}?`) && router.post(route('admin.pos.stays.check-out', booking.id), {}, opts());

    const paySum = payments.reduce((t, p) => t + toAmount(p.amount), 0);
    const cartTotal = totalOf(cart);
    const roomLines = folio.items.filter((l) => l.kind === 'room');
    const extraLines = folio.items.filter((l) => l.kind !== 'room');
    // Breakfasts and dinners rung up at the restaurant and charged to the room, item by item.
    const mealLines = chargedBills.flatMap((b) =>
        b.items.map((i) => ({
            ...i,
            meal: true,
            date: b.created_at,
            editable: staying && b.status === 'charged',
        })),
    );

    return (
        <AdminLayout
            title={`Room bill · ${booking.name}`}
            actions={
                <>
                    <button
                        type="button"
                        onClick={() => setModal('invoice')}
                        className="btn border border-stone-300 bg-white px-3 py-2 text-stone-700 hover:bg-stone-50 sm:px-4"
                        aria-label="View invoice"
                    >
                        <FileText className="h-4 w-4" /> <span className="hidden sm:inline">Invoice</span>
                    </button>
                    <PrintButton href={route('admin.pos.folio.print', booking.id)} label="Print bill" />
                    <PdfButton href={route('admin.pos.folio.pdf', booking.id)} label="PDF" />
                </>
            }
        >
            {/* A phone shows the guest, the bill, then the payments; a wide screen puts the guest and payments beside the bill. */}
            <div className={`grid max-w-6xl gap-4 sm:gap-6 lg:grid-cols-[1fr_340px] lg:grid-rows-[auto_1fr] ${open ? 'pb-28 lg:pb-0' : ''}`}>
                <section className="admin-panel p-4 sm:p-5 lg:col-start-2 lg:row-start-1 lg:self-start">
                    <div className="flex items-center justify-between gap-2">
                        <h3 className="font-semibold text-stone-900">{booking.name}</h3>
                        <StatusBadge status={booking.status} />
                    </div>
                    <dl className="mt-3 space-y-1 text-sm text-stone-600">
                        {stays.length > 1 ? (
                            <div>
                                <p className="font-medium text-stone-800">{stays.length} cottages on this bill</p>
                                <ul className="mt-1 space-y-0.5">
                                    {stays.map((s) => (
                                        <li key={s.id} className="flex items-center gap-1.5">
                                            <BedDouble className="h-3.5 w-3.5 text-forest-700" />
                                            {s.cottage}
                                            <span className="text-xs text-stone-500">
                                                · {s.guests} {s.guests === 1 ? 'guest' : 'guests'} · {s.reference}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        ) : (
                            <p>
                                {booking.cottage?.name}
                                {booking.package ? ` · ${booking.package.name}` : ''}
                            </p>
                        )}
                        <p>
                            {formatDate(booking.check_in)} – {formatDate(booking.check_out)} ({booking.nights}{' '}
                            {booking.nights === 1 ? 'night' : 'nights'})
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

                    {/* On a phone these sit in the bar at the bottom of the screen instead. */}
                    {beforeArrival && (
                        <div className="mt-4 hidden lg:block">
                            <button type="button" disabled={!advanceDue} onClick={() => setModal('advance')} className="btn-primary w-full">
                                <HandCoins className="h-4 w-4" /> Add advance
                            </button>
                        </div>
                    )}
                    {staying && (
                        <div className="mt-4 hidden space-y-2 lg:block">
                            <button
                                type="button"
                                disabled={folio.balance === 0}
                                onClick={() => openPay('advance')}
                                className="btn w-full border border-forest-700 bg-white text-forest-800 hover:bg-forest-50"
                            >
                                <HandCoins className="h-4 w-4" /> Add advance
                            </button>
                            <button type="button" disabled={folio.balance === 0} onClick={() => openPay('settle')} className="btn-primary w-full">
                                <Banknote className="h-4 w-4" /> Settle balance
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

                <section className="admin-panel lg:col-start-1 lg:row-span-2 lg:row-start-1 lg:self-start">
                    <header className="flex items-center justify-between border-b border-stone-200 px-4 py-3 sm:px-5">
                        <h2 className="font-mono font-semibold">{folio.number}</h2>
                        <StatusBadge status={folio.status} />
                    </header>

                    <ul className="divide-y divide-stone-100 text-sm">
                        {roomLines.map((l) => (
                            <BillLine key={l.id} editable={staying} onEdit={() => setEditLine(l)} amount={l.line_total}>
                                <span className="font-medium">{l.description}</span>
                                {l.list_price > l.unit_price && (
                                    <span className="block text-xs text-stone-500">
                                        <span className="line-through">{formatLKR(l.list_price)}</span>
                                        <span className="ml-2 font-medium text-amber-700">discount − {formatLKR(l.list_price - l.unit_price)}</span>
                                    </span>
                                )}
                            </BillLine>
                        ))}
                        {beforeArrival && (
                            <li className="bg-amber-50 px-4 py-3 text-sm text-amber-800 sm:px-5">
                                Advance received before arrival. The room charge of {formatLKR(stays.reduce((t, s) => t + s.total_price, 0))} is added
                                when the guest checks in.
                            </li>
                        )}
                        {mealLines.map((l) => (
                            <BillLine key={`m${l.id}`} editable={l.editable} onEdit={() => setEditLine(l)} amount={l.line_total}>
                                <span className="flex items-center gap-1.5">
                                    <UtensilsCrossed className="h-3.5 w-3.5 shrink-0 text-forest-700" />
                                    <span>
                                        {l.description} <span className="text-stone-500">× {l.quantity}</span>
                                    </span>
                                </span>
                                <span className="block pl-5 text-xs text-stone-500">
                                    {shortDate(l.date)} · {formatLKR(l.unit_price)} each
                                </span>
                            </BillLine>
                        ))}
                        {extraLines.map((l) => (
                            <BillLine key={l.id} editable={staying} onEdit={() => setEditLine(l)} amount={l.line_total}>
                                {l.description} <span className="text-stone-500">× {l.quantity}</span>
                                {l.list_price != null && l.list_price !== l.unit_price && (
                                    <span className="block text-xs text-stone-500">
                                        at {formatLKR(l.unit_price)} <span className="line-through">{formatLKR(l.list_price)}</span>
                                    </span>
                                )}
                            </BillLine>
                        ))}
                    </ul>

                    {staying && (
                        <div className="border-t border-stone-100 px-4 py-3 sm:px-5">
                            <button
                                type="button"
                                onClick={() => setModal('items')}
                                className="inline-flex min-h-11 items-center gap-1 text-sm font-medium text-forest-700 hover:underline"
                            >
                                <Plus className="h-4 w-4" /> Add extras (meals, laundry, tours, drinks…)
                            </button>
                            <p className="text-xs text-stone-500">Tap a line to change it. 10% service charge is added to food from the menu only.</p>
                        </div>
                    )}

                    <div className="space-y-3 border-t border-stone-200 px-4 py-4 sm:px-5">
                        {staying && (
                            <div className="flex flex-wrap items-end gap-2">
                                <div className="w-full sm:w-64">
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
                            <Total label="Subtotal" value={summary.subtotal} />
                            {summary.service_charge_amount > 0 && (
                                <Total label={`Service charge (${summary.service_charge_rate}%, food)`} value={summary.service_charge_amount} />
                            )}
                            {summary.discount_amount > 0 && <Total label="Discount" value={-summary.discount_amount} />}
                            <Total label="Total" value={summary.total} bold usd={<Usd lkr={summary.total} rate={folio.usd_rate} />} />
                            {summary.advance_amount > 0 && <Total label="Advance paid" value={-summary.advance_amount} />}
                            {summary.paid_amount - summary.advance_amount > 0 && (
                                <Total label="Paid" value={-(summary.paid_amount - summary.advance_amount)} />
                            )}
                            <Total label="Balance" value={summary.balance} bold usd={<Usd lkr={summary.balance} rate={folio.usd_rate} />} />
                        </dl>
                        <UsdRate billId={folio.id} rate={folio.usd_rate} editable={folio.status !== 'void'} only={BILL_ONLY} />
                    </div>
                </section>

                <section className="admin-panel p-4 sm:p-5 lg:col-start-2 lg:row-start-2 lg:self-start">
                    <h3 className="font-semibold text-stone-900">Payments & advances</h3>
                    <ul className="mt-2 divide-y divide-stone-100 text-sm">
                        {folio.payments.map((p) => {
                            const body = (
                                <>
                                    <span className="min-w-0 flex-1">
                                        {p.is_advance && (
                                            <span className="mr-1.5 rounded bg-forest-50 px-1.5 py-0.5 text-xs font-semibold text-forest-800">
                                                Advance
                                            </span>
                                        )}
                                        {methods[p.method] ?? p.method}
                                        <span className="block text-xs text-stone-500">
                                            {shortDate(p.created_at)}
                                            {p.user ? ` · ${p.user.name}` : ''}
                                            {p.reference ? ` · ${p.reference}` : ''}
                                        </span>
                                    </span>
                                    <span className="font-medium tabular-nums">{formatLKR(p.amount)}</span>
                                    {open && <Pencil className="h-3.5 w-3.5 shrink-0 text-stone-400" />}
                                </>
                            );
                            return (
                                <li key={p.id}>
                                    {open ? (
                                        <button
                                            type="button"
                                            onClick={() => setEditPayment(p)}
                                            className="-mx-2 flex min-h-11 w-[calc(100%+1rem)] items-center gap-3 rounded-md px-2 py-2 text-left hover:bg-stone-50"
                                        >
                                            {body}
                                        </button>
                                    ) : (
                                        <div className="flex items-center gap-3 py-2">{body}</div>
                                    )}
                                </li>
                            );
                        })}
                        {folio.payments.length === 0 && <li className="py-2 text-stone-500">Nothing paid yet.</li>}
                    </ul>
                </section>
            </div>

            {/* A phone's actions, always in reach at the bottom of the screen. */}
            {open && (
                <div className="fixed inset-x-0 bottom-0 z-30 border-t border-stone-200 bg-white/95 px-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] pt-2 shadow-[0_-4px_12px_rgba(0,0,0,0.06)] backdrop-blur lg:hidden print:hidden">
                    <div className="mb-2 flex items-baseline justify-between text-sm">
                        <span className="text-stone-600">Balance</span>
                        <span className="text-right">
                            <span className="text-lg font-bold tabular-nums text-stone-900">{formatLKR(folio.balance)}</span>{' '}
                            <Usd lkr={folio.balance} rate={folio.usd_rate} />
                        </span>
                    </div>
                    {beforeArrival ? (
                        <button type="button" disabled={!advanceDue} onClick={() => setModal('advance')} className="btn-primary w-full py-3">
                            <HandCoins className="h-4 w-4" /> Add advance
                        </button>
                    ) : folio.balance > 0 ? (
                        <div className="grid grid-cols-2 gap-2">
                            <button
                                type="button"
                                onClick={() => openPay('advance')}
                                className="btn justify-center border border-forest-700 bg-white py-3 text-forest-800 hover:bg-forest-50"
                            >
                                <HandCoins className="h-4 w-4" /> Advance
                            </button>
                            <button type="button" onClick={() => openPay('settle')} className="btn-primary justify-center py-3">
                                <Banknote className="h-4 w-4" /> Settle
                            </button>
                        </div>
                    ) : (
                        <button
                            type="button"
                            disabled={processing || booking.status !== 'checked_in'}
                            onClick={checkOut}
                            className="btn w-full justify-center bg-gold-500 py-3 text-forest-950 hover:bg-gold-600"
                        >
                            <LogOut className="h-4 w-4" /> Check out
                        </button>
                    )}
                </div>
            )}

            <AdvanceModal
                stay={modal === 'advance' ? { id: booking.id, name: booking.name } : null}
                due={advanceDue ?? 0}
                methods={methods}
                onClose={() => setModal(null)}
            />

            <InvoiceModal
                show={modal === 'invoice'}
                onClose={() => setModal(null)}
                booking={booking}
                folio={folio}
                stays={stays}
                chargedBills={chargedBills}
                summary={summary}
                methods={methods}
            />

            <EditLineModal bookingId={booking.id} line={editLine} onClose={() => setEditLine(null)} only={BILL_ONLY} />
            <EditPaymentModal bookingId={booking.id} payment={editPayment} methods={methods} onClose={() => setEditPayment(null)} only={BILL_ONLY} />

            <Modal show={modal === 'pay'} onClose={() => !processing && setModal(null)} maxWidth="lg">
                <div className="p-5 sm:p-6">
                    <div className="flex items-center justify-between">
                        <h2 className="text-lg font-semibold">{payMode === 'advance' ? 'Add advance' : 'Settle balance'}</h2>
                        <button type="button" onClick={() => setModal(null)} className="rounded-md p-2 hover:bg-stone-100" aria-label="Close">
                            <X className="h-5 w-5" />
                        </button>
                    </div>
                    <p className="mt-1 text-sm text-stone-500">
                        Balance {formatLKR(folio.balance)} <Usd lkr={folio.balance} rate={folio.usd_rate} />.{' '}
                        {payMode === 'advance'
                            ? 'Enter the advance received. It shows as an advance on the bill.'
                            : 'Take the whole balance before checkout.'}
                    </p>
                    <div className="mt-4">
                        <PaymentRows
                            rows={payments}
                            onChange={setPayments}
                            due={folio.balance}
                            methods={methods}
                            exact={false}
                            error={errors.payments}
                        />
                    </div>
                    <button
                        type="button"
                        disabled={processing || paySum <= 0 || paySum > folio.balance}
                        onClick={savePayments}
                        className="btn-primary mt-5 w-full py-3"
                    >
                        {processing ? 'Saving…' : `${payMode === 'advance' ? 'Add advance' : 'Receive'} ${formatLKR(paySum)}`}
                    </button>
                </div>
            </Modal>

            <Modal show={modal === 'items'} onClose={() => !processing && setModal(null)} maxWidth="2xl">
                <div className="p-4 sm:p-6">
                    <div className="flex items-center justify-between">
                        <h2 className="text-lg font-semibold">Add to room bill</h2>
                        <button type="button" onClick={() => setModal(null)} className="rounded-md p-2 hover:bg-stone-100" aria-label="Close">
                            <X className="h-5 w-5" />
                        </button>
                    </div>
                    <div className="mt-4 max-h-[45vh] overflow-y-auto sm:max-h-[50vh]">
                        <ItemPicker categories={categories} onPick={addToCart} quantities={quantitiesOf(cart)} compact />
                    </div>
                    <ManualItemForm onAdd={addManual} className="mt-3" />
                    {cart.length > 0 && (
                        <ul className="mt-4 divide-y divide-stone-100 rounded-lg border border-stone-200">
                            {cart.map((l) => (
                                <li key={l.key} className="flex items-center gap-1 px-3 py-2 text-sm sm:gap-2">
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate">{l.name}</p>
                                        <LinePrice line={l} onChange={(value) => setPrice(l.key, value)} />
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => setQty(l.key, l.quantity - 1)}
                                        className="rounded p-2 hover:bg-stone-100"
                                        aria-label="One less"
                                    >
                                        <Minus className="h-4 w-4" />
                                    </button>
                                    <span className="w-6 text-center">{l.quantity}</span>
                                    <button
                                        type="button"
                                        onClick={() => setQty(l.key, l.quantity + 1)}
                                        className="rounded p-2 hover:bg-stone-100"
                                        aria-label="One more"
                                    >
                                        <Plus className="h-4 w-4" />
                                    </button>
                                    <span className="w-20 text-right font-medium tabular-nums sm:w-24">{formatLKR(unitPrice(l) * l.quantity)}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                    {errors.cart && <p className="mt-2 text-sm text-red-600">{errors.cart}</p>}
                    {Object.keys(errors).some((k) => k.startsWith('cart.')) && (
                        <p className="mt-2 text-sm text-red-600">Check the names, prices and quantities.</p>
                    )}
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

/** A line on the room bill; on an open bill, tapping it opens it for editing. */
function BillLine({ children, amount, editable, onEdit }) {
    const body = (
        <>
            <span className="min-w-0 flex-1">{children}</span>
            <span className="whitespace-nowrap text-right tabular-nums">{formatLKR(amount)}</span>
            {editable ? <Pencil className="h-3.5 w-3.5 shrink-0 text-stone-400" /> : <span className="w-3.5 shrink-0" />}
        </>
    );

    return (
        <li>
            {editable ? (
                <button
                    type="button"
                    onClick={onEdit}
                    className="flex min-h-12 w-full items-center gap-3 px-4 py-3 text-left hover:bg-stone-50 sm:px-5"
                >
                    {body}
                </button>
            ) : (
                <div className="flex items-center gap-3 px-4 py-3 sm:px-5">{body}</div>
            )}
        </li>
    );
}

function Total({ label, value, bold, usd }) {
    return (
        <div
            className={`flex justify-between gap-3 ${bold ? 'border-t border-stone-200 pt-1 text-base font-bold text-stone-900' : 'text-stone-600'}`}
        >
            <dt>{label}</dt>
            <dd className="text-right tabular-nums">
                {value < 0 ? `− ${formatLKR(-value)}` : formatLKR(value)}
                {usd && <span className="block">{usd}</span>}
            </dd>
        </div>
    );
}
