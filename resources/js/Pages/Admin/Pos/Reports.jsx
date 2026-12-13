import AdminLayout from '@/Layouts/AdminLayout';
import { addDays, formatDate, formatLKR, toISODate } from '@/lib/format';
import { Link, router } from '@inertiajs/react';
import { Printer } from 'lucide-react';

export default function Reports({ filters, summary, payments, byItem, byCategory, openFolios, voided, stock }) {
    const apply = (changes) => router.get(route('admin.pos.reports'), { ...filters, ...changes }, { preserveState: true, replace: true });
    const today = toISODate(new Date());
    const monthStart = today.slice(0, 8) + '01';
    const preset = (from, to) => apply({ from, to });

    const tiles = [
        ['Restaurant sales', summary.restaurant_sales, `${summary.restaurant_bills} bills · ${formatLKR(summary.restaurant_discounts)} discounts`],
        ['Room charges', summary.room_charges, `${summary.room_invoices} stays checked in`],
        ['Extras on room bills', summary.folio_extras, summary.room_discounts ? `${formatLKR(summary.room_discounts)} room discounts` : 'laundry, tours…'],
        ['Money received', summary.collected, 'all payments taken'],
    ];

    return (
        <AdminLayout
            title="Sales reports"
            actions={
                <button
                    type="button"
                    onClick={() => window.print()}
                    className="btn border border-stone-300 bg-white px-4 py-2 text-stone-700 hover:bg-stone-50"
                >
                    <Printer className="h-4 w-4" /> Print
                </button>
            }
        >
            <div className="mb-6 flex flex-wrap items-center gap-3 print:hidden">
                <label className="flex items-center gap-2 text-sm text-stone-600">
                    From
                    <input
                        type="date"
                        className="input w-40"
                        value={filters.from}
                        onChange={(e) => apply({ from: e.target.value, to: e.target.value > filters.to ? e.target.value : filters.to })}
                    />
                </label>
                <label className="flex items-center gap-2 text-sm text-stone-600">
                    To
                    <input type="date" className="input w-40" min={filters.from} value={filters.to} onChange={(e) => apply({ to: e.target.value })} />
                </label>
                {[
                    ['Today', today, today],
                    ['Yesterday', addDays(today, -1), addDays(today, -1)],
                    ['Last 7 days', addDays(today, -6), today],
                    ['This month', monthStart, today],
                ].map(([label, from, to]) => (
                    <button
                        key={label}
                        type="button"
                        onClick={() => preset(from, to)}
                        className={`rounded-full px-3 py-1.5 text-sm ${filters.from === from && filters.to === to ? 'bg-forest-700 text-white' : 'bg-white text-stone-700 ring-1 ring-stone-200 hover:bg-stone-50'}`}
                    >
                        {label}
                    </button>
                ))}
            </div>
            <p className="mb-4 hidden text-sm print:block">
                {formatDate(filters.from)} – {formatDate(filters.to)}
            </p>

            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                {tiles.map(([label, value, note]) => (
                    <div key={label} className="admin-panel p-5">
                        <p className="text-xs font-medium uppercase text-stone-500">{label}</p>
                        <p className="mt-1 text-2xl font-bold text-stone-900">{formatLKR(value)}</p>
                        <p className="mt-1 text-xs text-stone-500">{note}</p>
                    </div>
                ))}
            </div>

            <div className="mt-6 grid gap-6 xl:grid-cols-2">
                <Table title="Payments by method" head={['Method', 'Payments', 'Amount']} empty="No payments.">
                    {payments.map((p) => (
                        <tr key={p.method}>
                            <td className="px-4 py-2.5">{p.method}</td>
                            <td className="px-4 py-2.5 text-right">{p.count}</td>
                            <td className="px-4 py-2.5 text-right font-medium">{formatLKR(p.total)}</td>
                        </tr>
                    ))}
                </Table>

                <Table title="Sales by category" note="before bill discounts" head={['Category', 'Qty', 'Amount']} empty="No items sold.">
                    {byCategory.map((c) => (
                        <tr key={c.category}>
                            <td className="px-4 py-2.5">{c.category}</td>
                            <td className="px-4 py-2.5 text-right">{c.quantity}</td>
                            <td className="px-4 py-2.5 text-right font-medium">{formatLKR(c.total)}</td>
                        </tr>
                    ))}
                </Table>

                <Table title="Sales by item" note="before bill discounts" head={['Item', 'Qty', 'Amount']} empty="No items sold.">
                    {byItem.map((i) => (
                        <tr key={i.description}>
                            <td className="px-4 py-2.5">{i.description}</td>
                            <td className="px-4 py-2.5 text-right">{i.quantity}</td>
                            <td className="px-4 py-2.5 text-right font-medium">{formatLKR(i.total)}</td>
                        </tr>
                    ))}
                </Table>

                <div className="space-y-6">
                    <Table title="Outstanding room bills" note="guests staying now" head={['Guest', 'Total', 'Balance']} empty="No open room bills.">
                        {openFolios.map((f) => (
                            <tr key={f.id}>
                                <td className="px-4 py-2.5">
                                    <Link href={route('admin.pos.folio.show', f.booking_id)} className="font-medium text-forest-700 hover:underline">
                                        {f.guest}
                                    </Link>
                                    <span className="block text-xs text-stone-500">
                                        {f.cottage} · leaves {formatDate(f.check_out, { day: 'numeric', month: 'short' })}
                                    </span>
                                </td>
                                <td className="px-4 py-2.5 text-right">{formatLKR(f.total)}</td>
                                <td className="px-4 py-2.5 text-right font-medium">{formatLKR(f.balance)}</td>
                            </tr>
                        ))}
                    </Table>

                    <Table title={`Voided bills (${summary.void_count})`} head={['Bill', 'Reason', 'Amount']} empty="No voided bills.">
                        {voided.map((b) => (
                            <tr key={b.id}>
                                <td className="px-4 py-2.5 font-mono text-xs">
                                    <Link href={route('admin.pos.bills.show', b.id)} className="text-forest-700 hover:underline">
                                        {b.number}
                                    </Link>
                                </td>
                                <td className="px-4 py-2.5">
                                    {b.void_reason}
                                    {b.voided_by && <span className="block text-xs text-stone-500">by {b.voided_by.name}</span>}
                                </td>
                                <td className="px-4 py-2.5 text-right text-stone-500 line-through">{formatLKR(b.total)}</td>
                            </tr>
                        ))}
                    </Table>
                </div>
            </div>

            {stock.length > 0 && (
                <div className="mt-6">
                    <Table
                        title="Stock"
                        note={`items that keep a count · ${formatDate(filters.from, { day: 'numeric', month: 'short' })} – ${formatDate(filters.to, { day: 'numeric', month: 'short' })}`}
                        head={['Item', 'At start', 'Added / adjusted', 'Sold', 'At end']}
                        empty="No items keep a stock count."
                    >
                        {stock.map((s) => (
                            <tr key={s.id}>
                                <td className="px-4 py-2.5">
                                    <Link href={route('admin.pos.items.edit', s.id)} className="font-medium text-forest-700 hover:underline">
                                        {s.name}
                                    </Link>
                                    {s.category && <span className="block text-xs text-stone-500">{s.category}</span>}
                                </td>
                                <td className="px-4 py-2.5 text-right tabular-nums">{s.opening}</td>
                                <td className="px-4 py-2.5 text-right tabular-nums text-stone-600">
                                    {s.adjusted > 0 ? `+${s.adjusted}` : s.adjusted < 0 ? `−${-s.adjusted}` : '–'}
                                </td>
                                <td className="px-4 py-2.5 text-right tabular-nums">{s.sold || '–'}</td>
                                <td className={`px-4 py-2.5 text-right font-semibold tabular-nums ${s.closing > 0 ? 'text-stone-900' : 'text-red-600'}`}>
                                    {s.closing}
                                </td>
                            </tr>
                        ))}
                    </Table>
                </div>
            )}
        </AdminLayout>
    );
}

function Table({ title, note, head, empty, children }) {
    const rows = [].concat(children).filter(Boolean);
    return (
        <section className="overflow-hidden admin-panel print:break-inside-avoid">
            <h2 className="border-b border-stone-200 px-4 py-3 font-semibold text-stone-900">
                {title} {note && <span className="text-xs font-normal text-stone-500">({note})</span>}
            </h2>
            <table className="min-w-full text-sm">
                <thead className="bg-stone-50 text-xs font-semibold uppercase text-stone-500">
                    <tr>
                        {head.map((h, i) => (
                            <th key={h} className={`px-4 py-2 ${i === 0 ? 'text-left' : 'text-right'}`}>
                                {h}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y divide-stone-100">
                    {rows.length ? (
                        rows
                    ) : (
                        <tr>
                            <td colSpan={head.length} className="px-4 py-6 text-center text-stone-500">
                                {empty}
                            </td>
                        </tr>
                    )}
                </tbody>
            </table>
        </section>
    );
}
