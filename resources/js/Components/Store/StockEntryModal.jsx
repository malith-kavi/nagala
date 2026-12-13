import Modal from '@/Components/Modal';
import Field from '@/Components/Site/Field';
import { formatLKR, toISODate } from '@/lib/format';
import { Link, useForm } from '@inertiajs/react';
import { Info, X } from 'lucide-react';
import { useEffect } from 'react';

const blank = () => ({
    store_item_id: '',
    quantity: '',
    cost: '',
    purchased_on: toISODate(new Date()),
    supplier: '',
    note: '',
});

/** Add a raw stock purchase. Entries can't be changed afterwards, so the form says so. */
export default function StockEntryModal({ show, onClose, items }) {
    const { data, setData, post, processing, errors, clearErrors, reset } = useForm(blank());

    useEffect(() => {
        if (show) {
            setData(blank());
            clearErrors();
        }
    }, [show]); // eslint-disable-line react-hooks/exhaustive-deps

    const close = () => !processing && onClose();
    const item = items.find((i) => String(i.id) === String(data.store_item_id));
    const qty = Number(data.quantity);
    const cost = Number(data.cost);
    const perUnit = item && qty > 0 && cost > 0 ? cost / qty : null;

    const submit = (e) => {
        e.preventDefault();
        post(route('admin.store.entries.store'), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onClose();
            },
        });
    };

    return (
        <Modal show={show} onClose={close} maxWidth="lg">
            <form onSubmit={submit} className="space-y-4 p-6">
                <div className="flex items-center justify-between">
                    <h2 className="text-lg font-semibold text-stone-900">Add raw stock</h2>
                    <button type="button" onClick={close} className="rounded-md p-1 hover:bg-stone-100" aria-label="Close">
                        <X className="h-5 w-5" />
                    </button>
                </div>

                {items.length === 0 ? (
                    <p className="rounded-lg bg-amber-50 p-4 text-sm text-amber-800">
                        There are no store items yet.{' '}
                        <Link href={route('admin.store.items.index')} className="font-semibold underline">
                            Add your raw stock items
                        </Link>{' '}
                        first, such as Rice (kg) or Gas (cylinder).
                    </p>
                ) : (
                    <>
                        <Field label="Item *" error={errors.store_item_id}>
                            <select className="input" value={data.store_item_id} onChange={(e) => setData('store_item_id', e.target.value)} autoFocus>
                                <option value="">Choose an item…</option>
                                {items.map((i) => (
                                    <option key={i.id} value={i.id}>
                                        {i.name} ({i.unit})
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label={`Quantity${item ? ` (${item.unit})` : ''} *`} error={errors.quantity}>
                                <input
                                    className="input"
                                    type="number"
                                    inputMode="decimal"
                                    min="0.01"
                                    step="0.01"
                                    value={data.quantity}
                                    onChange={(e) => setData('quantity', e.target.value)}
                                />
                            </Field>
                            <Field
                                label="Total cost (LKR) *"
                                error={errors.cost}
                                hint={perUnit !== null ? `${formatLKR(perUnit)} per ${item.unit}` : undefined}
                            >
                                <input
                                    className="input"
                                    inputMode="numeric"
                                    value={data.cost}
                                    onChange={(e) => setData('cost', e.target.value.replace(/[^\d]/g, ''))}
                                />
                            </Field>
                            <Field label="Purchase date *" error={errors.purchased_on}>
                                <input
                                    className="input"
                                    type="date"
                                    max={toISODate(new Date())}
                                    value={data.purchased_on}
                                    onChange={(e) => setData('purchased_on', e.target.value)}
                                />
                            </Field>
                            <Field label="Supplier" error={errors.supplier}>
                                <input className="input" value={data.supplier} onChange={(e) => setData('supplier', e.target.value)} />
                            </Field>
                        </div>
                        <Field label="Note" error={errors.note}>
                            <input className="input" value={data.note} onChange={(e) => setData('note', e.target.value)} />
                        </Field>
                        <p className="flex items-start gap-2 text-xs text-stone-500">
                            <Info className="mt-0.5 h-3.5 w-3.5 shrink-0" />
                            Stock entries are permanent. Check the quantity, cost and date before saving.
                        </p>
                    </>
                )}

                <div className="flex justify-end gap-2">
                    <button type="button" onClick={close} className="btn-secondary">
                        Cancel
                    </button>
                    {items.length > 0 && (
                        <button type="submit" disabled={processing} className="btn-primary">
                            {processing ? 'Saving…' : 'Add stock'}
                        </button>
                    )}
                </div>
            </form>
        </Modal>
    );
}
