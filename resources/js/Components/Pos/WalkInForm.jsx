import { SegmentedControl } from '@/Components/Admin/ui';
import Field from '@/Components/Site/Field';
import { addDays, formatLKR, nightsBetween } from '@/lib/format';
import { useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, BedDouble, Globe, Home, Lock, Plus, Trash2 } from 'lucide-react';
import { useRef, useState } from 'react';
import DiscountInput from './DiscountInput';
import { discountFor, toAmount } from './money';
import PaymentRows, { newPayment } from './PaymentRows';
import { Usd, cleanRate, lastRate, rememberRate } from './UsdRate';

export const SOURCE_OPTIONS = [
    { value: 'local', label: 'Local', icon: Home },
    { value: 'booking_com', label: 'Booking.com', icon: Globe },
];

// Phones show the form in two steps (the stay, then the guest and payment); wider screens show it whole.
const isPhone = () => !window.matchMedia('(min-width: 640px)').matches;
// Server errors that belong to the first step, so a phone goes back to show them.
const STAY_ERROR = /^(check_in|check_out|rooms|external_reference)/;

const roomFor = (c) => ({
    cottage_id: c?.id ?? '',
    guests: Math.min(2, c?.max_guests ?? 2),
    rate_per_night: c?.booking_com_price ?? c?.price_per_night ?? 0,
});

/**
 * A booking taken at the front desk, used by the Rooms page and the New sale page's Booking tab.
 * One guest can take several cottages at once (a row each): they are booked together and share
 * one room bill. Local bookings use each cottage's fixed price; Booking.com bookings start from
 * the cottage's Booking.com rate, which staff can change to match what Booking.com charged.
 * A discount on the room price and an advance can be taken with the booking.
 * The server works the price out again, so the numbers here are only a preview.
 * For a guest who wants dollars, "Show in USD" takes an LKR-per-USD rate: the prices here show in
 * USD beside the LKR, and the room bill keeps the rate so its folio and invoice do too.
 * On a phone the form is two steps, so neither is too long for the screen: the stay (dates,
 * cottages, rate), then the guest, discount and advance.
 */
export default function WalkInForm({ cottages, today, customers = [], methods = {}, initial = {}, freeLabel = 'free tonight', onDone, onCancel }) {
    const firstCottage = cottages.find((c) => String(c.id) === String(initial.cottage_id)) ?? cottages.find((c) => c.free > 0) ?? cottages[0];
    const source = initial.source ?? 'local';

    const { data, setData, post, processing, errors, reset, transform } = useForm({
        rooms: [roomFor(firstCottage)],
        check_in: initial.check_in ?? today,
        check_out: initial.check_out ?? addDays(initial.check_in ?? today, 1),
        name: '',
        phone: '',
        email: '',
        notes: '',
        check_in_now: true,
        source,
        external_reference: '',
        discount: { type: 'amount', value: '' },
        payments: [],
        usd_rate: '',
    });

    const [step, setStep] = useState(1);
    const [showUsd, setShowUsd] = useState(false);
    // Only a ticked "Show in USD" puts dollars beside the prices.
    const usdRate = showUsd ? data.usd_rate : '';
    const formRef = useRef(null);
    const multiple = data.rooms.length > 1;

    // Start each step at its top: the form sits in a modal that scrolls.
    const goTo = (n) => {
        setStep(n);
        requestAnimationFrame(() => formRef.current?.closest('#modal')?.scrollTo({ top: 0 }));
    };

    const byId = (id) => cottages.find((c) => String(c.id) === String(id));
    const nights = nightsBetween(data.check_in, data.check_out);
    const bookingCom = data.source === 'booking_com';
    const checkingIn = data.check_in_now && data.check_in === today;

    const rateOf = (room) => (bookingCom ? toAmount(room.rate_per_night) : (byId(room.cottage_id)?.price_per_night ?? 0));
    const gross = data.rooms.reduce((t, r) => t + nights * rateOf(r), 0);
    const discount = discountFor(gross, data.discount.type, data.discount.value);
    const total = gross - discount;
    const advance = data.payments.reduce((t, p) => t + toAmount(p.amount), 0);
    const cashShort = data.payments.some((p) => p.method === 'cash' && p.tendered && toAmount(p.tendered) < toAmount(p.amount));

    // Units of a cottage still free for another row, after the rows already taking it.
    const freeFor = (cottage, rowIndex) => cottage.free - data.rooms.filter((r, i) => i !== rowIndex && String(r.cottage_id) === String(cottage.id)).length;
    const overbooked = cottages.some((c) => freeFor(c, -1) < 0);

    const setRoom = (i, patch) => setData('rooms', data.rooms.map((r, j) => (j === i ? { ...r, ...patch } : r)));
    const pickCottage = (i, id) => {
        const c = byId(id);
        setRoom(i, { cottage_id: id, guests: Math.min(Number(data.rooms[i].guests) || 1, c?.max_guests ?? 20), rate_per_night: c?.booking_com_price ?? c?.price_per_night ?? 0 });
    };
    const addRoom = () => {
        const next = cottages.find((c) => freeFor(c, -1) > 0);
        setData('rooms', [...data.rooms, roomFor(next ?? cottages[0])]);
    };

    const pickCustomer = (id) => {
        const c = customers.find((x) => String(x.id) === id);
        if (c) setData((d) => ({ ...d, name: c.name, phone: c.phone ?? '', email: c.email ?? '' }));
    };

    const submit = (e) => {
        e.preventDefault();
        // On a phone the first step's button only moves on, once the browser has checked its fields.
        if (step === 1 && isPhone()) {
            goTo(2);
            return;
        }
        transform((d) => ({
            ...d,
            // A local booking never sends a rate: its price is the cottage's own.
            rooms: d.rooms.map((r) => ({
                cottage_id: r.cottage_id,
                guests: r.guests,
                ...(d.source === 'booking_com' ? { rate_per_night: r.rate_per_night } : {}),
            })),
            external_reference: d.source === 'booking_com' ? d.external_reference : undefined,
            discount: undefined,
            discount_type: toAmount(d.discount.value) > 0 ? d.discount.type : null,
            discount_value: toAmount(d.discount.value),
            payments: d.payments
                .filter((p) => toAmount(p.amount) > 0)
                .map((p) => ({ method: p.method, amount: toAmount(p.amount), tendered: p.tendered ? toAmount(p.tendered) : null, reference: p.reference || null })),
            usd_rate: showUsd && Number(d.usd_rate) > 0 ? d.usd_rate : null,
        }));
        post(route('admin.pos.rooms.walk-in'), {
            preserveScroll: true,
            onSuccess: () => {
                if (usdRate) rememberRate(usdRate);
                reset();
                onDone?.();
            },
            onError: (errs) => {
                if (isPhone() && Object.keys(errs).some((k) => STAY_ERROR.test(k))) goTo(1);
            },
        });
    };

    return (
        <form ref={formRef} onSubmit={submit} className="space-y-5">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 className="text-lg font-semibold text-stone-900">Walk-in booking</h2>
                    <p className="text-xs font-medium text-stone-500 sm:hidden">
                        Step {step} of 2 · {step === 1 ? 'Stay' : 'Guest & payment'}
                    </p>
                </div>
                <div className={step === 1 ? '' : 'hidden sm:block'}>
                    <SegmentedControl label="Price" options={SOURCE_OPTIONS} value={data.source} onChange={(v) => setData('source', v)} />
                </div>
            </div>

            {/* Step 1: the stay. */}
            <div className={`space-y-5 sm:block ${step === 1 ? '' : 'hidden'}`}>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Check-in *" error={errors.check_in}>
                        <input
                            type="date"
                            className="input"
                            min={today}
                            value={data.check_in}
                            onChange={(e) =>
                                setData((d) => ({
                                    ...d,
                                    check_in: e.target.value,
                                    check_out: d.check_out <= e.target.value ? addDays(e.target.value, 1) : d.check_out,
                                }))
                            }
                        />
                    </Field>
                    <Field label="Check-out *" error={errors.check_out}>
                        <input
                            type="date"
                            className="input"
                            min={addDays(data.check_in || today, 1)}
                            value={data.check_out}
                            onChange={(e) => setData('check_out', e.target.value)}
                        />
                    </Field>
                </div>

                <div>
                    <div className="mb-1.5 flex items-center justify-between">
                        <span className="label mb-0">{multiple ? `Cottages (${data.rooms.length})` : 'Cottage'} *</span>
                        <span className="text-xs text-stone-500">
                            {bookingCom ? 'Booking.com rate / night — change it to match the reservation' : 'Local rate / night, from the cottage settings'}
                        </span>
                    </div>
                    <ul className="space-y-2">
                        {data.rooms.map((room, i) => {
                            const cottage = byId(room.cottage_id);
                            return (
                                <li key={i} className="rounded-lg border border-stone-200 p-2.5">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <BedDouble className="h-4 w-4 shrink-0 text-forest-700" />
                                        <select
                                            className="input min-w-0 flex-1"
                                            value={room.cottage_id}
                                            onChange={(e) => pickCottage(i, e.target.value)}
                                            aria-label={`Cottage ${i + 1}`}
                                        >
                                            {cottages.map((c) => {
                                                const free = freeFor(c, i);
                                                return (
                                                    <option key={c.id} value={c.id} disabled={free <= 0 && String(c.id) !== String(room.cottage_id)}>
                                                        {c.name} — {free > 0 ? `${free} ${freeLabel}` : 'full'}
                                                    </option>
                                                );
                                            })}
                                        </select>
                                        <label className="flex items-center gap-1.5 text-sm text-stone-600">
                                            Guests
                                            <input
                                                type="number"
                                                min="1"
                                                max={cottage?.max_guests ?? 20}
                                                className="input w-16 px-2"
                                                value={room.guests}
                                                onChange={(e) => setRoom(i, { guests: e.target.value })}
                                            />
                                        </label>
                                        {bookingCom ? (
                                            <input
                                                type="number"
                                                min="0"
                                                step="1"
                                                inputMode="numeric"
                                                className="input w-28"
                                                value={room.rate_per_night}
                                                onChange={(e) => setRoom(i, { rate_per_night: e.target.value })}
                                                aria-label={`Booking.com rate per night for cottage ${i + 1}`}
                                                required
                                            />
                                        ) : (
                                            <span className="flex w-28 items-center justify-between rounded-lg border border-stone-200 bg-stone-50 px-2.5 py-2 text-sm text-stone-700">
                                                {formatLKR(cottage?.price_per_night ?? 0)}
                                                <Lock className="h-3.5 w-3.5 text-stone-400" aria-label="Not editable" />
                                            </span>
                                        )}
                                        {multiple && (
                                            <button
                                                type="button"
                                                onClick={() => setData('rooms', data.rooms.filter((_, j) => j !== i))}
                                                className="rounded-md p-2 text-red-600 hover:bg-red-50"
                                                aria-label={`Remove cottage ${i + 1}`}
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </button>
                                        )}
                                    </div>
                                    {(errors[`rooms.${i}.guests`] || errors[`rooms.${i}.rate_per_night`] || errors[`rooms.${i}.cottage_id`]) && (
                                        <p className="mt-1 text-sm text-red-600">
                                            {errors[`rooms.${i}.guests`] || errors[`rooms.${i}.rate_per_night`] || errors[`rooms.${i}.cottage_id`]}
                                        </p>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                    {errors.rooms && <p className="mt-1 text-sm text-red-600">{errors.rooms}</p>}
                    {overbooked && <p className="mt-1 text-sm text-red-600">More of a cottage is picked than is free for these dates.</p>}
                    {data.rooms.length < 10 && cottages.some((c) => freeFor(c, -1) > 0) && (
                        <button type="button" onClick={addRoom} className="mt-2 inline-flex items-center gap-1 text-sm font-medium text-forest-700 hover:underline">
                            <Plus className="h-4 w-4" /> Add another cottage for this guest
                        </button>
                    )}
                </div>

                {bookingCom && (
                    <Field label="Booking.com reference" error={errors.external_reference}>
                        <input
                            className="input"
                            placeholder="Confirmation number from Booking.com"
                            value={data.external_reference}
                            onChange={(e) => setData('external_reference', e.target.value)}
                        />
                    </Field>
                )}

                {/* Phones only: the first step ends here, with what the stay costs so far. */}
                <div className="flex items-center justify-between gap-3 border-t border-stone-100 pt-4 sm:hidden">
                    <p className="text-sm text-stone-600">
                        {data.rooms.length} {multiple ? 'cottages' : 'cottage'} · {nights} {nights === 1 ? 'night' : 'nights'}
                        <span className="block text-base font-bold tabular-nums text-stone-900">{formatLKR(gross)}</span>
                        <Usd lkr={gross} rate={usdRate} className="block text-xs font-medium text-stone-500" />
                    </p>
                    <div className="flex gap-2">
                        {onCancel && (
                            <button type="button" onClick={onCancel} className="btn-secondary">
                                Cancel
                            </button>
                        )}
                        <button type="submit" disabled={overbooked || nights < 1} className="btn-primary">
                            Next <ArrowRight className="h-4 w-4" />
                        </button>
                    </div>
                </div>
            </div>

            {/* Step 2: the guest, the price and the advance. */}
            <div className={`space-y-5 sm:block ${step === 2 ? '' : 'hidden'}`}>
                <div className="grid gap-4 sm:grid-cols-2">
                    {customers.length > 0 && (
                        <Field label="Fill from a saved customer" className="sm:col-span-2">
                            <select className="input" defaultValue="" onChange={(e) => pickCustomer(e.target.value)}>
                                <option value="">—</option>
                                {customers.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name}
                                        {c.phone ? ` · ${c.phone}` : ''}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    )}
                    <Field label="Guest name *" error={errors.name}>
                        <input className="input" value={data.name} onChange={(e) => setData('name', e.target.value)} />
                    </Field>
                    <Field label="Phone *" error={errors.phone}>
                        <input className="input" inputMode="tel" value={data.phone} onChange={(e) => setData('phone', e.target.value)} />
                    </Field>
                    <Field label="Email" error={errors.email} className="sm:col-span-2">
                        <input type="email" className="input" value={data.email} onChange={(e) => setData('email', e.target.value)} />
                    </Field>
                    <Field label="Notes" error={errors.notes} className="sm:col-span-2">
                        <textarea rows="2" className="input" value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
                    </Field>
                    <Field label="Discount on the room price" error={errors.discount_value} hint={multiple ? 'For all the cottages together.' : undefined}>
                        <DiscountInput type={data.discount.type} value={data.discount.value} onChange={(d) => setData('discount', d)} />
                    </Field>
                </div>

                <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                    <label className="flex items-center gap-2 text-sm font-medium text-stone-800">
                        <input
                            type="checkbox"
                            className="rounded text-forest-700"
                            checked={showUsd}
                            onChange={(e) => {
                                setShowUsd(e.target.checked);
                                if (e.target.checked && !data.usd_rate) setData('usd_rate', lastRate());
                            }}
                        />
                        Show in USD too
                    </label>
                    {showUsd && (
                        <label className="flex items-center gap-2 text-sm text-stone-600">
                            LKR per USD
                            <input
                                className="input w-24 py-1.5 text-right"
                                inputMode="decimal"
                                placeholder="e.g. 300"
                                value={data.usd_rate}
                                onChange={(e) => setData('usd_rate', cleanRate(e.target.value))}
                                required
                            />
                        </label>
                    )}
                    {errors.usd_rate && <p className="w-full text-sm text-red-600">{errors.usd_rate}</p>}
                </div>

                <div className="rounded-lg bg-cream-100 p-3 text-sm">
                    <dl className="space-y-1">
                        {data.rooms.map((room, i) => (
                            <div key={i} className="flex justify-between gap-3 text-stone-700">
                                <dt>
                                    {byId(room.cottage_id)?.name ?? 'Cottage'} · {nights} {nights === 1 ? 'night' : 'nights'} × {formatLKR(rateOf(room))}
                                </dt>
                                <dd className="text-right tabular-nums">
                                    {formatLKR(nights * rateOf(room))}
                                    <Usd lkr={nights * rateOf(room)} rate={usdRate} className="block text-xs text-stone-500" />
                                </dd>
                            </div>
                        ))}
                        {discount > 0 && (
                            <div className="flex justify-between gap-3 font-medium text-amber-700">
                                <dt>Discount{data.discount.type === 'percent' ? ` (${toAmount(data.discount.value)}%)` : ''}</dt>
                                <dd className="tabular-nums">− {formatLKR(discount)}</dd>
                            </div>
                        )}
                        <div className="flex justify-between gap-3 border-t border-stone-200 pt-1 text-base font-bold text-stone-900">
                            <dt>
                                Total
                                {bookingCom && <span className="ml-2 text-xs font-normal text-[#003580]">Booking.com price</span>}
                            </dt>
                            <dd className="text-right tabular-nums">
                                {formatLKR(total)}
                                <Usd lkr={total} rate={usdRate} className="block text-xs font-medium text-stone-500" />
                            </dd>
                        </div>
                        {advance > 0 && (
                            <div className="flex justify-between gap-3 text-stone-700">
                                <dt>Balance after the advance</dt>
                                <dd className="text-right tabular-nums">
                                    {formatLKR(Math.max(0, total - advance))}
                                    <Usd lkr={Math.max(0, total - advance)} rate={usdRate} className="block text-xs text-stone-500" />
                                </dd>
                            </div>
                        )}
                    </dl>
                </div>

                <div>
                    <label className="flex items-center gap-2 text-sm font-medium text-stone-800">
                        <input
                            type="checkbox"
                            className="rounded text-forest-700"
                            checked={data.payments.length > 0}
                            onChange={(e) => setData('payments', e.target.checked ? [newPayment(0)] : [])}
                        />
                        Advance received {checkingIn ? 'on arrival' : 'with the booking'}
                    </label>
                    {data.payments.length > 0 && (
                        <div className="mt-2">
                            <PaymentRows
                                rows={data.payments}
                                onChange={(rows) => setData('payments', rows)}
                                due={total}
                                methods={methods}
                                exact={false}
                                error={errors.payments}
                            />
                        </div>
                    )}
                </div>

                <div className="flex flex-wrap items-center justify-between gap-3">
                    {data.check_in === today ? (
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                className="rounded text-forest-700"
                                checked={data.check_in_now}
                                onChange={(e) => setData('check_in_now', e.target.checked)}
                            />
                            Check in now
                        </label>
                    ) : (
                        <span />
                    )}
                    <div className="flex gap-2">
                        <button type="button" onClick={() => goTo(1)} className="btn-secondary sm:hidden">
                            <ArrowLeft className="h-4 w-4" /> Back
                        </button>
                        {onCancel && (
                            <button type="button" onClick={onCancel} className="btn-secondary hidden sm:inline-flex">
                                Cancel
                            </button>
                        )}
                        <button type="submit" disabled={processing || overbooked || advance > total || cashShort} className="btn-primary">
                            {processing ? 'Saving…' : checkingIn ? (multiple ? `Book ${data.rooms.length} & check in` : 'Book & check in') : multiple ? `Book ${data.rooms.length} cottages` : 'Save booking'}
                        </button>
                    </div>
                </div>
            </div>
        </form>
    );
}
