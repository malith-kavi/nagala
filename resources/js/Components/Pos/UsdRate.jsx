import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

const LAST_RATE_KEY = 'pos-usd-rate';

/** The dollar rate last saved on this device, offered as a suggestion. */
export const lastRate = () => {
    try {
        return localStorage.getItem(LAST_RATE_KEY) || '';
    } catch {
        return '';
    }
};

/** An LKR amount in dollars at `rate` (LKR for one dollar), or null without a rate. */
export const toUsd = (lkr, rate) => (Number(rate) > 0 ? Number(lkr || 0) / Number(rate) : null);

export const formatUSD = (amount) => `USD ${Number(amount || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

/** "≈ USD 150.00", for beside an LKR total; nothing when the bill has no rate. */
export function Usd({ lkr, rate, className = 'text-xs font-medium text-stone-500' }) {
    const usd = toUsd(lkr, rate);
    return usd === null ? null : <span className={className}>≈ {formatUSD(usd)}</span>;
}

/** Keep only digits and one decimal point, two places at most. */
export const cleanRate = (value) => {
    const [whole, ...rest] = String(value).replace(/[^\d.]/g, '').split('.');
    return rest.length ? `${whole}.${rest.join('').slice(0, 2)}` : whole;
};

/**
 * The LKR to USD rate on a bill, so its total shows in dollars too. The rate last saved on this
 * device is offered as a suggestion; only a saved rate is shown on the bill and its PDF.
 * `only` limits what reloads after saving.
 */
/** Remember a rate on this device for next time. */
export const rememberRate = (rate) => {
    try {
        if (rate) localStorage.setItem(LAST_RATE_KEY, rate);
    } catch {
        // Private mode: no suggestion next time.
    }
};

export default function UsdRate({ billId, rate, editable = true, only }) {
    const saved = rate ? String(Number(rate)) : '';
    const [value, setValue] = useState(saved);
    const [processing, setProcessing] = useState(false);
    const suggestion = lastRate();

    useEffect(() => setValue(saved), [saved]);

    if (!editable) {
        return saved ? <p className="text-xs text-stone-500">Dollar rate: LKR {saved} = USD 1</p> : null;
    }

    const save = (next = value) => {
        if (next === saved) return;
        router.patch(
            route('admin.pos.bills.usd-rate', billId),
            { usd_rate: next || null },
            {
                preserveScroll: true,
                only,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => rememberRate(next),
            },
        );
    };

    const dirty = value !== saved;

    return (
        <form
            className="flex flex-wrap items-center justify-end gap-2 text-sm"
            onSubmit={(e) => {
                e.preventDefault();
                save();
            }}
        >
            <label htmlFor={`usd-rate-${billId}`} className="text-stone-600">
                LKR per USD
            </label>
            <input
                id={`usd-rate-${billId}`}
                className="input w-24 py-1.5 text-right"
                inputMode="decimal"
                placeholder={suggestion || 'e.g. 300'}
                value={value}
                onChange={(e) => setValue(cleanRate(e.target.value))}
            />
            {!value && suggestion && !saved && (
                <button type="button" onClick={() => save(suggestion)} className="text-xs font-medium text-forest-700 hover:underline">
                    Use {suggestion}
                </button>
            )}
            {dirty && (
                <button type="submit" disabled={processing} className="btn border border-stone-300 bg-white px-3 py-1.5 text-stone-700 hover:bg-stone-50">
                    {processing ? 'Saving…' : value ? 'Save rate' : 'Remove rate'}
                </button>
            )}
        </form>
    );
}
