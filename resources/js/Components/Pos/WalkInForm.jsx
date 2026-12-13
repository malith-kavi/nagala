import { SegmentedControl } from '@/Components/Admin/ui';
import Field from '@/Components/Site/Field';
import { addDays, formatLKR, nightsBetween } from '@/lib/format';
import { useForm } from '@inertiajs/react';
import { Globe, Home, Lock } from 'lucide-react';

export const SOURCE_OPTIONS = [
    { value: 'local', label: 'Local', icon: Home },
    { value: 'booking_com', label: 'Booking.com', icon: Globe },
];

/**
 * A booking taken at the front desk, used by the Rooms page and the New sale page's Booking tab.
 * Local bookings use the cottage's fixed price; Booking.com bookings start from the cottage's
 * Booking.com rate, which staff can change to match what Booking.com charged.
 * The server works the price out again, so the numbers here are only a preview.
 */
export default function WalkInForm({ cottages, today, customers = [], initial = {}, freeLabel = 'free tonight', onDone, onCancel }) {
    const firstCottage = cottages.find((c) => String(c.id) === String(initial.cottage_id)) ?? cottages.find((c) => c.free > 0) ?? cottages[0];
    const source = initial.source ?? 'local';

    const { data, setData, post, processing, errors, reset, transform } = useForm({
        cottage_id: firstCottage?.id ?? '',
        check_in: initial.check_in ?? today,
        check_out: initial.check_out ?? addDays(initial.check_in ?? today, 1),
        guests: Math.min(2, firstCottage?.max_guests ?? 2),
        name: '',
        phone: '',
        email: '',
        notes: '',
        check_in_now: true,
        source,
        rate_per_night: firstCottage?.booking_com_price ?? firstCottage?.price_per_night ?? 0,
        external_reference: '',
    });

    const cottage = cottages.find((c) => String(c.id) === String(data.cottage_id));
    const nights = nightsBetween(data.check_in, data.check_out);
    const bookingCom = data.source === 'booking_com';
    const rate = bookingCom ? Number(data.rate_per_night) || 0 : (cottage?.price_per_night ?? 0);
    const checkingIn = data.check_in_now && data.check_in === today;

    const pickCottage = (id) => {
        const c = cottages.find((x) => String(x.id) === String(id));
        setData((d) => ({ ...d, cottage_id: id, rate_per_night: c?.booking_com_price ?? c?.price_per_night ?? 0 }));
    };

    const pickCustomer = (id) => {
        const c = customers.find((x) => String(x.id) === id);
        if (c) setData((d) => ({ ...d, name: c.name, phone: c.phone ?? '', email: c.email ?? '' }));
    };

    const submit = (e) => {
        e.preventDefault();
        // A local booking never sends a rate: its price is the cottage's own.
        transform((d) => (d.source === 'booking_com' ? d : { ...d, rate_per_night: undefined, external_reference: undefined }));
        post(route('admin.pos.rooms.walk-in'), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onDone?.();
            },
        });
    };

    return (
        <form onSubmit={submit} className="space-y-5">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-lg font-semibold text-stone-900">Walk-in booking</h2>
                <SegmentedControl label="Price" options={SOURCE_OPTIONS} value={data.source} onChange={(v) => setData('source', v)} />
            </div>

            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Cottage *" error={errors.cottage_id} className="sm:col-span-2">
                    <select className="input" value={data.cottage_id} onChange={(e) => pickCottage(e.target.value)}>
                        {cottages.map((c) => (
                            <option key={c.id} value={c.id}>
                                {c.name} — {c.free > 0 ? `${c.free} ${freeLabel}` : 'full'}
                            </option>
                        ))}
                    </select>
                </Field>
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

                <Field
                    label={bookingCom ? 'Booking.com rate / night (LKR) *' : 'Local rate / night (LKR)'}
                    error={errors.rate_per_night}
                    hint={bookingCom ? 'Change it to match the Booking.com reservation.' : 'Fixed price from the cottage settings.'}
                >
                    {bookingCom ? (
                        <input
                            type="number"
                            min="0"
                            step="1"
                            inputMode="numeric"
                            className="input"
                            value={data.rate_per_night}
                            onChange={(e) => setData('rate_per_night', e.target.value)}
                            required
                        />
                    ) : (
                        <div className="flex items-center justify-between rounded-lg border border-stone-200 bg-stone-50 px-3 py-2 text-sm text-stone-700">
                            {formatLKR(cottage?.price_per_night ?? 0)}
                            <Lock className="h-3.5 w-3.5 text-stone-400" aria-label="Not editable" />
                        </div>
                    )}
                </Field>
                <Field label="Guests *" error={errors.guests}>
                    <input
                        type="number"
                        min="1"
                        max={cottage?.max_guests ?? 20}
                        className="input"
                        value={data.guests}
                        onChange={(e) => setData('guests', e.target.value)}
                    />
                </Field>
                {bookingCom && (
                    <Field label="Booking.com reference" error={errors.external_reference} className="sm:col-span-2">
                        <input
                            className="input"
                            placeholder="Confirmation number from Booking.com"
                            value={data.external_reference}
                            onChange={(e) => setData('external_reference', e.target.value)}
                        />
                    </Field>
                )}
                {customers.length > 0 && (
                    <Field label="Fill from a saved customer">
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
            </div>

            <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-cream-100 p-3 text-sm">
                <span className="text-stone-700">
                    {nights} {nights === 1 ? 'night' : 'nights'} × {formatLKR(rate)} ={' '}
                    <strong className="text-base text-stone-900">{formatLKR(nights * rate)}</strong>
                    {bookingCom && <span className="ml-2 text-xs text-[#003580]">Booking.com price</span>}
                </span>
                {data.check_in === today && (
                    <label className="flex items-center gap-2">
                        <input
                            type="checkbox"
                            className="rounded text-forest-700"
                            checked={data.check_in_now}
                            onChange={(e) => setData('check_in_now', e.target.checked)}
                        />
                        Check in now
                    </label>
                )}
            </div>

            <div className="flex justify-end gap-2">
                {onCancel && (
                    <button type="button" onClick={onCancel} className="btn-secondary">
                        Cancel
                    </button>
                )}
                <button type="submit" disabled={processing} className="btn-primary">
                    {processing ? 'Saving…' : checkingIn ? 'Book & check in' : 'Save booking'}
                </button>
            </div>
        </form>
    );
}
