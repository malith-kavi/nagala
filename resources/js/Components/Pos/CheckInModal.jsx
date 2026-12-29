import Modal from '@/Components/Modal';
import { formatLKR } from '@/lib/format';
import { router, usePage } from '@inertiajs/react';
import { BedDouble, LogIn, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { toAmount } from './money';
import PaymentRows, { newPayment } from './PaymentRows';

const paymentPayload = (rows) =>
    rows
        .filter((p) => toAmount(p.amount) > 0)
        .map((p) => ({ method: p.method, amount: toAmount(p.amount), tendered: p.tendered ? toAmount(p.tendered) : null, reference: p.reference || null }));

/**
 * Checking a guest in, with the advance they pay on arrival if any. A guest who booked several
 * cottages checks into all of them at once, onto one room bill.
 * `stay` is { id, name, cottages: [names], total, paid }.
 */
export function CheckInModal({ stay, methods, onClose }) {
    const { errors } = usePage().props;
    const [payments, setPayments] = useState([]);
    const [processing, setProcessing] = useState(false);

    useEffect(() => {
        if (stay) setPayments([newPayment(0)]);
    }, [stay?.id]); // eslint-disable-line react-hooks/exhaustive-deps

    if (!stay) return <Modal show={false} onClose={onClose} />;

    const balance = Math.max(0, stay.total - stay.paid);
    const sum = payments.reduce((t, p) => t + toAmount(p.amount), 0);
    const cashShort = payments.some((p) => p.method === 'cash' && p.tendered && toAmount(p.tendered) < toAmount(p.amount));
    const group = stay.cottages.length > 1;

    const submit = () =>
        router.post(
            route('admin.pos.stays.check-in', stay.id),
            { payments: paymentPayload(payments) },
            { onStart: () => setProcessing(true), onFinish: () => setProcessing(false), onSuccess: onClose },
        );

    return (
        <Modal show onClose={() => !processing && onClose()} maxWidth="lg">
            <div className="p-6">
                <div className="flex items-center justify-between">
                    <h2 className="text-lg font-semibold">Check in {stay.name}</h2>
                    <button type="button" onClick={onClose} className="rounded-md p-1 hover:bg-stone-100" aria-label="Close">
                        <X className="h-5 w-5" />
                    </button>
                </div>
                <p className="mt-1 flex flex-wrap items-center gap-1.5 text-sm text-stone-600">
                    <BedDouble className="h-4 w-4 text-forest-700" />
                    {group ? `All ${stay.cottages.length} cottages: ${stay.cottages.join(', ')}` : stay.cottages[0]}
                </p>

                <dl className="mt-4 space-y-1 rounded-lg bg-cream-100 p-3 text-sm">
                    <div className="flex justify-between">
                        <dt className="text-stone-600">Room charge</dt>
                        <dd className="font-medium">{formatLKR(stay.total)}</dd>
                    </div>
                    {stay.paid > 0 && (
                        <div className="flex justify-between">
                            <dt className="text-stone-600">Advance already paid</dt>
                            <dd className="font-medium">− {formatLKR(stay.paid)}</dd>
                        </div>
                    )}
                    <div className="flex justify-between border-t border-stone-200 pt-1 font-semibold">
                        <dt>Balance</dt>
                        <dd>{formatLKR(balance)}</dd>
                    </div>
                </dl>

                {balance > 0 && (
                    <div className="mt-4">
                        <p className="mb-2 text-sm font-medium text-stone-800">
                            Advance paid now <span className="font-normal text-stone-500">(optional, leave empty for none)</span>
                        </p>
                        <PaymentRows rows={payments} onChange={setPayments} due={balance} methods={methods} exact={false} error={errors.payments} />
                    </div>
                )}
                {errors.booking && <p className="mt-3 rounded-lg bg-red-50 p-3 text-sm text-red-700">{errors.booking}</p>}

                <div className="mt-5 flex justify-end gap-2">
                    <button type="button" onClick={onClose} className="btn-secondary">
                        Cancel
                    </button>
                    <button type="button" disabled={processing || sum > balance || cashShort} onClick={submit} className="btn-primary">
                        <LogIn className="h-4 w-4" />
                        {processing ? 'Checking in…' : sum > 0 ? `Check in · take ${formatLKR(sum)}` : 'Check in'}
                    </button>
                </div>
            </div>
        </Modal>
    );
}

/** An advance on a booking before arrival (a deposit), up to `due`. `stay` is { id, name }. */
export function AdvanceModal({ stay, due, methods, onClose }) {
    const { errors } = usePage().props;
    const [payments, setPayments] = useState([]);
    const [processing, setProcessing] = useState(false);

    useEffect(() => {
        if (stay) setPayments([newPayment(0)]);
    }, [stay?.id]); // eslint-disable-line react-hooks/exhaustive-deps

    const sum = payments.reduce((t, p) => t + toAmount(p.amount), 0);
    const cashShort = payments.some((p) => p.method === 'cash' && p.tendered && toAmount(p.tendered) < toAmount(p.amount));

    const submit = () =>
        router.post(
            route('admin.pos.stays.advance', stay.id),
            { payments: paymentPayload(payments) },
            { preserveScroll: true, onStart: () => setProcessing(true), onFinish: () => setProcessing(false), onSuccess: onClose },
        );

    return (
        <Modal show={!!stay} onClose={() => !processing && onClose()} maxWidth="lg">
            {stay && (
                <div className="p-6">
                    <div className="flex items-center justify-between">
                        <h2 className="text-lg font-semibold">Advance from {stay.name}</h2>
                        <button type="button" onClick={onClose} className="rounded-md p-1 hover:bg-stone-100" aria-label="Close">
                            <X className="h-5 w-5" />
                        </button>
                    </div>
                    <p className="mt-1 text-sm text-stone-500">
                        Up to {formatLKR(due)} still to pay for the room. It goes on the room bill and counts at checkout.
                    </p>
                    <div className="mt-4">
                        <PaymentRows rows={payments} onChange={setPayments} due={due} methods={methods} exact={false} error={errors.payments} />
                    </div>
                    <button
                        type="button"
                        disabled={processing || sum <= 0 || sum > due || cashShort}
                        onClick={submit}
                        className="btn-primary mt-5 w-full py-3"
                    >
                        {processing ? 'Saving…' : `Receive ${formatLKR(sum)}`}
                    </button>
                </div>
            )}
        </Modal>
    );
}
