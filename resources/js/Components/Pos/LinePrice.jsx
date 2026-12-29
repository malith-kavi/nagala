import { formatLKR } from '@/lib/format';
import { Pencil, RotateCcw } from 'lucide-react';
import { useState } from 'react';
import { unitPrice } from './cart';
import { toAmount } from './money';

/**
 * A cart line's price. Tap it to set another price for this order only (a special rate, a
 * half portion, on the house); the menu price is unchanged and stays on the bill for the record.
 * A manual line's price is simply changed.
 */
export default function LinePrice({ line, onChange }) {
    const [editing, setEditing] = useState(false);
    const [draft, setDraft] = useState('');
    const changed = line.customPrice != null;

    const start = () => {
        setDraft(String(unitPrice(line)));
        setEditing(true);
    };
    const commit = () => {
        setEditing(false);
        if (draft.trim() === '') return;
        onChange(Math.min(10000000, toAmount(draft)));
    };

    if (editing) {
        return (
            <input
                className="mt-0.5 w-28 rounded-md border-forest-500 px-2 py-0.5 text-sm tabular-nums focus:border-forest-600 focus:ring-forest-600"
                inputMode="numeric"
                autoFocus
                value={draft}
                onChange={(e) => setDraft(e.target.value.replace(/[^\d]/g, ''))}
                onFocus={(e) => e.target.select()}
                onBlur={commit}
                onKeyDown={(e) => {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        e.currentTarget.blur();
                    }
                    if (e.key === 'Escape') setEditing(false);
                }}
                aria-label={`Price of ${line.name}`}
            />
        );
    }

    return (
        <p className="flex items-center gap-1.5 text-xs">
            <button
                type="button"
                onClick={start}
                className={`-mx-1 inline-flex items-center gap-1 rounded px-1 hover:bg-stone-100 ${changed ? 'font-semibold text-amber-700' : 'text-stone-500'}`}
                title={line.manual ? 'Change the price' : 'Change the price for this order'}
            >
                {formatLKR(unitPrice(line))}
                <Pencil className="h-3 w-3" />
            </button>
            {line.manual && <span className="rounded bg-stone-100 px-1 text-[10px] font-medium uppercase text-stone-500">manual</span>}
            {changed && (
                <>
                    <span className="text-stone-400 line-through">{formatLKR(line.price)}</span>
                    <button
                        type="button"
                        onClick={() => onChange(null)}
                        className="rounded p-0.5 text-stone-500 hover:bg-stone-100"
                        aria-label="Back to the menu price"
                        title="Back to the menu price"
                    >
                        <RotateCcw className="h-3 w-3" />
                    </button>
                </>
            )}
        </p>
    );
}
