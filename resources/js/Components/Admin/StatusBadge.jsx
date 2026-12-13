const styles = {
    pending: 'bg-amber-100 text-amber-800',
    confirmed: 'bg-green-100 text-green-800',
    cancelled: 'bg-stone-200 text-stone-600',
    checked_in: 'bg-sky-100 text-sky-800',
    checked_out: 'bg-stone-200 text-stone-700',
    // Bills
    paid: 'bg-green-100 text-green-800',
    charged: 'bg-sky-100 text-sky-800',
    settled: 'bg-stone-200 text-stone-700',
    open: 'bg-amber-100 text-amber-800',
    void: 'bg-red-100 text-red-700',
};

const labels = { charged: 'on room' };

export default function StatusBadge({ status }) {
    return (
        <span className={`inline-block whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ${styles[status] ?? styles.cancelled}`}>
            {labels[status] ?? String(status).replace('_', ' ')}
        </span>
    );
}
