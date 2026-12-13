import { EmptyState, Panel } from '@/Components/Admin/ui';
import Modal from '@/Components/Modal';
import Field from '@/Components/Site/Field';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatLKR, formatQty } from '@/lib/format';
import { useForm } from '@inertiajs/react';
import { Boxes, Pencil, Plus, X } from 'lucide-react';
import { useEffect, useState } from 'react';

const UNITS = ['kg', 'g', 'l', 'ml', 'pcs', 'pack', 'bottle', 'box', 'cylinder', 'dozen'];

export default function StoreItems({ items }) {
    // null = closed, {} = new item, an item = editing it.
    const [editing, setEditing] = useState(null);

    return (
        <AdminLayout
            title="Store items"
            actions={
                <button type="button" onClick={() => setEditing({})} className="btn-primary px-4 py-2">
                    <Plus className="h-4 w-4" /> New item
                </button>
            }
        >
            <p className="mb-5 max-w-2xl text-sm text-stone-600">
                The raw stock items you buy. Each purchase on the Raw stock page picks one of these. Items with purchases can't be deleted; switch one
                off to hide it from the add form.
            </p>

            <Panel padded={false}>
                {items.length === 0 ? (
                    <EmptyState
                        icon={Boxes}
                        title="No store items yet"
                        action={
                            <button type="button" onClick={() => setEditing({})} className="btn-primary">
                                <Plus className="h-4 w-4" /> Add the first item
                            </button>
                        }
                    >
                        For example Rice (kg), Coconut oil (l), Eggs (pcs) or Gas (cylinder).
                    </EmptyState>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-stone-200 text-sm">
                            <thead className="bg-stone-50 text-left text-xs font-semibold uppercase tracking-wider text-stone-500">
                                <tr>
                                    <th className="px-4 py-3">Item</th>
                                    <th className="px-4 py-3">Unit</th>
                                    <th className="px-4 py-3 text-right">Purchases</th>
                                    <th className="px-4 py-3 text-right">Total added</th>
                                    <th className="px-4 py-3 text-right">Total cost</th>
                                    <th className="w-12 px-2" />
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-stone-100">
                                {items.map((i) => (
                                    <tr key={i.id} className={i.is_active ? '' : 'text-stone-400'}>
                                        <td className="px-4 py-3 font-medium">
                                            <span className={i.is_active ? 'text-stone-900' : ''}>{i.name}</span>
                                            {!i.is_active && (
                                                <span className="ml-2 rounded-full bg-stone-100 px-2 py-0.5 text-[10px] font-semibold uppercase text-stone-500">Off</span>
                                            )}
                                        </td>
                                        <td className="px-4 py-3">{i.unit}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">{i.entries}</td>
                                        <td className="whitespace-nowrap px-4 py-3 text-right tabular-nums">
                                            {formatQty(i.quantity)} {i.unit}
                                        </td>
                                        <td className="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums">{formatLKR(i.cost)}</td>
                                        <td className="px-2 text-right">
                                            <button
                                                type="button"
                                                onClick={() => setEditing(i)}
                                                className="rounded-md p-1.5 text-stone-500 hover:bg-stone-100 hover:text-stone-900"
                                                aria-label={`Edit ${i.name}`}
                                            >
                                                <Pencil className="h-4 w-4" />
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Panel>

            <ItemFormModal item={editing} onClose={() => setEditing(null)} />
        </AdminLayout>
    );
}

function ItemFormModal({ item, onClose }) {
    const show = item !== null;
    const isNew = !item?.id;
    const { data, setData, post, put, processing, errors, clearErrors } = useForm({ name: '', unit: '', is_active: true });

    useEffect(() => {
        if (show) {
            setData({ name: item.name ?? '', unit: item.unit ?? '', is_active: item.is_active ?? true });
            clearErrors();
        }
    }, [item]); // eslint-disable-line react-hooks/exhaustive-deps

    const close = () => !processing && onClose();

    const submit = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };
        isNew ? post(route('admin.store.items.store'), options) : put(route('admin.store.items.update', item.id), options);
    };

    return (
        <Modal show={show} onClose={close} maxWidth="md">
            <form onSubmit={submit} className="space-y-4 p-6">
                <div className="flex items-center justify-between">
                    <h2 className="text-lg font-semibold text-stone-900">{isNew ? 'New store item' : `Edit ${item?.name}`}</h2>
                    <button type="button" onClick={close} className="rounded-md p-1 hover:bg-stone-100" aria-label="Close">
                        <X className="h-5 w-5" />
                    </button>
                </div>
                <Field label="Name *" error={errors.name}>
                    <input className="input" value={data.name} onChange={(e) => setData('name', e.target.value)} placeholder="e.g. Rice" autoFocus />
                </Field>
                <Field label="Unit *" error={errors.unit} hint="How it's measured when you buy it.">
                    <input className="input" list="store-units" value={data.unit} onChange={(e) => setData('unit', e.target.value)} placeholder="e.g. kg" />
                    <datalist id="store-units">
                        {UNITS.map((u) => (
                            <option key={u} value={u} />
                        ))}
                    </datalist>
                </Field>
                <label className="flex items-center gap-2 text-sm text-stone-700">
                    <input
                        type="checkbox"
                        className="rounded border-stone-300 text-forest-600 focus:ring-forest-500"
                        checked={data.is_active}
                        onChange={(e) => setData('is_active', e.target.checked)}
                    />
                    Active (shown when adding stock)
                </label>
                <div className="flex justify-end gap-2">
                    <button type="button" onClick={close} className="btn-secondary">
                        Cancel
                    </button>
                    <button type="submit" disabled={processing} className="btn-primary">
                        {processing ? 'Saving…' : isNew ? 'Add item' : 'Save changes'}
                    </button>
                </div>
            </form>
        </Modal>
    );
}
