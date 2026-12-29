import { formatLKR } from '@/lib/format';
import { Plus, Trash2 } from 'lucide-react';
import { toAmount } from './money';

export const newPayment = (amount = 0, method = 'cash') => ({ method, amount: amount ? String(amount) : '', tendered: '', reference: '' });

/**
 * Split payments: each row is a method and an amount; cash rows can take the amount handed over
 * and show the change, the others a reference (card slip or transfer number).
 * `exact` is a till sale (rows must add up to `due`); otherwise rows may come to less (an advance).
 */
export default function PaymentRows({ rows, onChange, due, methods, exact = true, error }) {
    const sum = rows.reduce((t, r) => t + toAmount(r.amount), 0);
    const left = due - sum;
    const set = (i, patch) => onChange(rows.map((r, j) => (j === i ? { ...r, ...patch } : r)));

    return (
        <div className="space-y-3">
            {rows.map((row, i) => {
                const change = row.method === 'cash' && row.tendered ? toAmount(row.tendered) - toAmount(row.amount) : null;
                return (
                    <div key={i} className="rounded-lg border border-stone-200 p-3">
                        <div className="flex flex-wrap gap-2 sm:flex-nowrap">
                            <select className="input w-full sm:w-40 sm:shrink-0" value={row.method} onChange={(e) => set(i, { method: e.target.value })} aria-label="Method">
                                {Object.entries(methods).map(([key, label]) => (
                                    <option key={key} value={key}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                            <input
                                className="input min-w-0 flex-1 text-right font-semibold"
                                inputMode="numeric"
                                placeholder="Amount"
                                value={row.amount}
                                onChange={(e) => set(i, { amount: e.target.value.replace(/[^\d]/g, '') })}
                                aria-label="Amount"
                            />
                            {rows.length > 1 && (
                                <button
                                    type="button"
                                    onClick={() => onChange(rows.filter((_, j) => j !== i))}
                                    className="rounded-md p-2 text-red-600 hover:bg-red-50"
                                    aria-label="Remove payment"
                                >
                                    <Trash2 className="h-4 w-4" />
                                </button>
                            )}
                        </div>
                        {row.method === 'cash' ? (
                            <div className="mt-2 flex items-center gap-2">
                                <input
                                    className="input"
                                    inputMode="numeric"
                                    placeholder="Cash received (optional)"
                                    value={row.tendered}
                                    onChange={(e) => set(i, { tendered: e.target.value.replace(/[^\d]/g, '') })}
                                    aria-label="Cash received"
                                />
                                {change !== null && (
                                    <span className={`shrink-0 text-sm font-semibold ${change < 0 ? 'text-red-600' : 'text-forest-700'}`}>
                                        {change < 0 ? 'Short ' + formatLKR(-change) : 'Change ' + formatLKR(change)}
                                    </span>
                                )}
                            </div>
                        ) : (
                            <input
                                className="input mt-2"
                                placeholder={row.method === 'card' ? 'Card slip / approval no. (optional)' : 'Transfer reference (optional)'}
                                value={row.reference}
                                onChange={(e) => set(i, { reference: e.target.value })}
                                aria-label="Reference"
                            />
                        )}
                    </div>
                );
            })}

            <div className="flex items-center justify-between text-sm">
                <button
                    type="button"
                    onClick={() => onChange([...rows, newPayment(Math.max(0, left), rows.some((r) => r.method === 'cash') ? 'card' : 'cash')])}
                    className="inline-flex items-center gap-1 font-medium text-forest-700 hover:underline"
                >
                    <Plus className="h-4 w-4" /> Split payment
                </button>
                <span className={left === 0 || (!exact && left > 0) ? 'text-stone-600' : 'font-semibold text-red-600'}>
                    {left > 0 ? `${exact ? 'Still due' : 'Balance after'}: ${formatLKR(left)}` : left < 0 ? `Over by ${formatLKR(-left)}` : 'Fully covered'}
                </span>
            </div>
            {error && <p className="text-sm text-red-600">{error}</p>}
        </div>
    );
}
