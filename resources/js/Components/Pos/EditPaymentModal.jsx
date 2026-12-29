import Modal from '@/Components/Modal';
import { formatLKR } from '@/lib/format';
import { router, usePage } from '@inertiajs/react';
import { Trash2, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { toAmount } from './money';

/** Correcting a payment or advance taken on an open room bill, or removing one entered by mistake. */
export default function EditPaymentModal({ bookingId, payment, methods, onClose, only }) {
    const { errors } = usePage().props;
    const [form, setForm] = useState({ method: 'cash', amount: '', reference: '' });
    const [processing, setProcessing] = useState(false);

    useEffect(() => {
        if (payment) setForm({ method: payment.method, amount: String(payment.amount), reference: payment.reference ?? '' });
    }, [payment?.id]); // eslint-disable-line react-hooks/exhaustive-deps

    const opts = { preserveScroll: true, only, onStart: () => setProcessing(true), onFinish: () => setProcessing(false), onSuccess: onClose };
    const what = payment?.is_advance ? 'advance' : 'payment';

    const save = (e) => {
        e.preventDefault();
        router.patch(
            route('admin.pos.folio.payments.update', [bookingId, payment.id]),
            { method: form.method, amount: toAmount(form.amount), reference: form.method === 'cash' ? null : form.reference || null },
            opts,
        );
    };

    const remove = () =>
        window.confirm(`Remove this ${what} of ${formatLKR(payment.amount)}?`) &&
        router.delete(route('admin.pos.folio.payments.destroy', [bookingId, payment.id]), opts);

    return (
        <Modal show={!!payment} onClose={() => !processing && onClose()} maxWidth="md">
            {payment && (
                <form onSubmit={save} className="space-y-4 p-5 sm:p-6">
                    <div className="flex items-center justify-between">
                        <h2 className="text-lg font-semibold">Edit {what}</h2>
                        <button type="button" onClick={onClose} className="rounded-md p-2 hover:bg-stone-100" aria-label="Close">
                            <X className="h-5 w-5" />
                        </button>
                    </div>

                    <div className="grid gap-3 sm:grid-cols-2">
                        <label className="block">
                            <span className="label">Method</span>
                            <select className="input" value={form.method} onChange={(e) => setForm({ ...form, method: e.target.value })}>
                                {Object.entries(methods).map(([key, label]) => (
                                    <option key={key} value={key}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="block">
                            <span className="label">Amount (LKR)</span>
                            <input
                                className="input text-right text-lg font-semibold"
                                inputMode="numeric"
                                value={form.amount}
                                onChange={(e) => setForm({ ...form, amount: e.target.value.replace(/[^\d]/g, '') })}
                                required
                            />
                        </label>
                    </div>
                    {form.method !== 'cash' && (
                        <label className="block">
                            <span className="label">Reference</span>
                            <input className="input" value={form.reference} onChange={(e) => setForm({ ...form, reference: e.target.value })} />
                        </label>
                    )}
                    {(errors.amount || errors.method) && <p className="rounded-lg bg-red-50 p-3 text-sm text-red-700">{errors.amount || errors.method}</p>}

                    <div className="flex flex-col-reverse gap-2 pt-1 sm:flex-row sm:items-center">
                        <button
                            type="button"
                            disabled={processing}
                            onClick={remove}
                            className="btn justify-center border border-red-200 bg-white text-red-700 hover:bg-red-50 sm:mr-auto"
                        >
                            <Trash2 className="h-4 w-4" /> Remove
                        </button>
                        <button type="submit" disabled={processing || toAmount(form.amount) <= 0} className="btn-primary justify-center py-3 sm:ml-auto">
                            {processing ? 'Saving…' : `Save · ${formatLKR(toAmount(form.amount))}`}
                        </button>
                    </div>
                </form>
            )}
        </Modal>
    );
}
