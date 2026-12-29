import Modal from '@/Components/Modal';
import { formatLKR } from '@/lib/format';
import { router, usePage } from '@inertiajs/react';
import { Minus, Plus, Trash2, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { toAmount } from './money';

/**
 * Correcting a line on an open room bill: the room charge (description and amount), an extra,
 * or a breakfast/dinner item charged from the restaurant (name, price and quantity).
 * `line` is { id, kind, description, unit_price, quantity, list_price, meal }; `meal` marks an
 * item on a charged restaurant bill. `only` limits what reloads after saving.
 */
export default function EditLineModal({ bookingId, line, onClose, only }) {
    const { errors } = usePage().props;
    const [form, setForm] = useState({ description: '', price: '', quantity: 1 });
    const [processing, setProcessing] = useState(false);

    useEffect(() => {
        if (line) setForm({ description: line.description, price: String(line.unit_price), quantity: line.quantity });
    }, [line?.id, line?.meal]); // eslint-disable-line react-hooks/exhaustive-deps

    const room = line?.kind === 'room';
    const routes = line?.meal ? ['admin.pos.folio.meals.update', 'admin.pos.folio.meals.destroy'] : ['admin.pos.folio.items.update', 'admin.pos.folio.items.destroy'];
    const opts = { preserveScroll: true, only, onStart: () => setProcessing(true), onFinish: () => setProcessing(false), onSuccess: onClose };
    const total = toAmount(form.price) * (room ? 1 : form.quantity);
    const fieldError = errors.line || errors.description || errors.unit_price || errors.quantity;

    const save = (e) => {
        e.preventDefault();
        router.patch(
            route(routes[0], [bookingId, line.id]),
            { description: form.description, unit_price: toAmount(form.price), quantity: room ? 1 : form.quantity },
            opts,
        );
    };

    const remove = () => window.confirm(`Remove ${line.description} from the bill?`) && router.delete(route(routes[1], [bookingId, line.id]), opts);

    return (
        <Modal show={!!line} onClose={() => !processing && onClose()} maxWidth="md">
            {line && (
                <form onSubmit={save} className="space-y-4 p-5 sm:p-6">
                    <div className="flex items-center justify-between">
                        <h2 className="text-lg font-semibold">{room ? 'Edit room charge' : 'Edit item'}</h2>
                        <button type="button" onClick={onClose} className="rounded-md p-2 hover:bg-stone-100" aria-label="Close">
                            <X className="h-5 w-5" />
                        </button>
                    </div>

                    <label className="block">
                        <span className="label">{room ? 'Description' : 'Item name'}</span>
                        <input className="input" value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} required />
                    </label>

                    <div className="flex items-end gap-3">
                        <label className="block flex-1">
                            <span className="label">{room ? 'Room charge (LKR)' : 'Price each (LKR)'}</span>
                            <input
                                className="input text-right text-lg font-semibold"
                                inputMode="numeric"
                                value={form.price}
                                onChange={(e) => setForm({ ...form, price: e.target.value.replace(/[^\d]/g, '') })}
                                required
                            />
                        </label>
                        {!room && (
                            <div>
                                <span className="label">Qty</span>
                                <div className="flex items-center rounded-lg border border-stone-300">
                                    <button
                                        type="button"
                                        onClick={() => setForm({ ...form, quantity: Math.max(1, form.quantity - 1) })}
                                        className="p-3 hover:bg-stone-100"
                                        aria-label="One less"
                                    >
                                        <Minus className="h-4 w-4" />
                                    </button>
                                    <span className="w-8 text-center font-semibold">{form.quantity}</span>
                                    <button
                                        type="button"
                                        onClick={() => setForm({ ...form, quantity: Math.min(999, form.quantity + 1) })}
                                        className="p-3 hover:bg-stone-100"
                                        aria-label="One more"
                                    >
                                        <Plus className="h-4 w-4" />
                                    </button>
                                </div>
                            </div>
                        )}
                    </div>
                    {room && line.list_price > 0 && (
                        <p className="text-xs text-stone-500">Booked at {formatLKR(line.list_price)} before its discount.</p>
                    )}
                    {fieldError && <p className="rounded-lg bg-red-50 p-3 text-sm text-red-700">{fieldError}</p>}

                    <div className="flex flex-col-reverse gap-2 pt-1 sm:flex-row sm:items-center">
                        {!room && (
                            <button
                                type="button"
                                disabled={processing}
                                onClick={remove}
                                className="btn justify-center border border-red-200 bg-white text-red-700 hover:bg-red-50 sm:mr-auto"
                            >
                                <Trash2 className="h-4 w-4" /> Remove
                            </button>
                        )}
                        <button type="submit" disabled={processing || !form.description.trim()} className="btn-primary justify-center py-3 sm:ml-auto">
                            {processing ? 'Saving…' : `Save · ${formatLKR(total)}`}
                        </button>
                    </div>
                </form>
            )}
        </Modal>
    );
}
