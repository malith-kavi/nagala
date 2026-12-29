import { Plus, X } from 'lucide-react';
import { useState } from 'react';
import { manualLine } from './cart';
import { toAmount } from './money';

/**
 * "+ Manual item": a name, a price and a quantity for something that isn't on the menu
 * (a taxi, a damaged towel, a one-off dish). It goes on the bill as typed and keeps no stock.
 */
export default function ManualItemForm({ onAdd, className = '' }) {
    const [open, setOpen] = useState(false);
    const [data, setData] = useState({ name: '', price: '', quantity: '1' });

    const name = data.name.trim();
    const valid = name !== '' && data.price !== '' && toAmount(data.quantity) > 0;

    const add = () => {
        if (!valid) return;
        onAdd(manualLine({ name: name.slice(0, 120), price: Math.min(10000000, toAmount(data.price)), quantity: Math.min(999, toAmount(data.quantity)) }));
        setData({ name: '', price: '', quantity: '1' });
        setOpen(false);
    };

    if (!open) {
        return (
            <button
                type="button"
                onClick={() => setOpen(true)}
                className={`inline-flex items-center gap-1 text-sm font-medium text-forest-700 hover:underline ${className}`}
            >
                <Plus className="h-4 w-4" /> Manual item
            </button>
        );
    }

    const onKeyDown = (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            add();
        }
        if (e.key === 'Escape') setOpen(false);
    };

    return (
        <div className={`rounded-lg border border-forest-200 bg-forest-50/40 p-2.5 ${className}`}>
            <div className="flex items-center justify-between">
                <span className="text-xs font-semibold uppercase tracking-wide text-stone-600">Manual item</span>
                <button type="button" onClick={() => setOpen(false)} className="rounded p-0.5 text-stone-500 hover:bg-stone-100" aria-label="Close">
                    <X className="h-4 w-4" />
                </button>
            </div>
            <div className="mt-2 flex gap-2">
                <input
                    className="input min-w-0 flex-1 py-1.5 text-sm"
                    placeholder="Description"
                    maxLength={120}
                    autoFocus
                    value={data.name}
                    onChange={(e) => setData({ ...data, name: e.target.value })}
                    onKeyDown={onKeyDown}
                    aria-label="Manual item description"
                />
                <input
                    className="input w-24 py-1.5 text-right text-sm"
                    inputMode="numeric"
                    placeholder="Price"
                    value={data.price}
                    onChange={(e) => setData({ ...data, price: e.target.value.replace(/[^\d]/g, '') })}
                    onKeyDown={onKeyDown}
                    aria-label="Manual item price"
                />
                <input
                    className="input w-14 py-1.5 text-center text-sm"
                    inputMode="numeric"
                    value={data.quantity}
                    onChange={(e) => setData({ ...data, quantity: e.target.value.replace(/[^\d]/g, '') })}
                    onKeyDown={onKeyDown}
                    aria-label="Manual item quantity"
                />
                <button type="button" disabled={!valid} onClick={add} className="btn-primary shrink-0 px-3 py-1.5 text-sm">
                    Add
                </button>
            </div>
        </div>
    );
}
