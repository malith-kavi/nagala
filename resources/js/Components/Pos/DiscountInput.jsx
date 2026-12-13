export default function DiscountInput({ type, value, onChange, error }) {
    return (
        <div>
            <div className="flex gap-2">
                <select
                    className="input w-28 shrink-0"
                    value={type || 'amount'}
                    onChange={(e) => onChange({ type: e.target.value, value })}
                    aria-label="Discount type"
                >
                    <option value="amount">LKR</option>
                    <option value="percent">%</option>
                </select>
                <input
                    className="input"
                    inputMode="numeric"
                    placeholder="0"
                    value={value || ''}
                    onChange={(e) => onChange({ type: type || 'amount', value: e.target.value.replace(/[^\d]/g, '') })}
                    aria-label="Discount"
                />
            </div>
            {error && <p className="mt-1 text-sm text-red-600">{error}</p>}
        </div>
    );
}
