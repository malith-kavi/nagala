import Pagination from '@/Components/Admin/Pagination';
import { EmptyState, Panel, StatCard } from '@/Components/Admin/ui';
import StockEntryModal from '@/Components/Store/StockEntryModal';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatDate, formatLKR, formatQty } from '@/lib/format';
import { router } from '@inertiajs/react';
import { CalendarRange, ChevronLeft, ChevronRight, PackagePlus, Plus, TrendingDown, TrendingUp, Wallet } from 'lucide-react';
import { useState } from 'react';

const monthLabel = (ym, month = 'long') => formatDate(`${ym}-01`, { month, year: 'numeric' });

const shiftMonth = (ym, delta) => {
    const [y, m] = ym.split('-').map(Number);
    const d = new Date(y, m - 1 + delta, 1);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
};

export default function StoreIndex({ filters, months, summary, byItem, entries, items }) {
    const [adding, setAdding] = useState(false);
    const month = filters.month;
    const year = month.slice(0, 4);
    const go = (m) => m && router.get(route('admin.store.index'), { month: m }, { preserveState: true, preserveScroll: true, replace: true });

    const change = summary.cost - summary.previous_cost;
    const maxCost = Math.max(...months.map((m) => m.cost), 1);

    return (
        <AdminLayout
            title="Raw stock"
            actions={
                <button type="button" onClick={() => setAdding(true)} className="btn-primary px-4 py-2">
                    <Plus className="h-4 w-4" /> Add stock
                </button>
            }
        >
            {/* Month picker */}
            <div className="mb-5 flex flex-wrap items-center gap-2">
                <button type="button" onClick={() => go(shiftMonth(month, -1))} className="btn-secondary px-2.5 py-2" aria-label="Previous month">
                    <ChevronLeft className="h-4 w-4" />
                </button>
                <input type="month" className="input w-auto" value={month} onChange={(e) => go(e.target.value)} aria-label="Month" />
                <button type="button" onClick={() => go(shiftMonth(month, 1))} className="btn-secondary px-2.5 py-2" aria-label="Next month">
                    <ChevronRight className="h-4 w-4" />
                </button>
                <h2 className="ml-2 text-lg font-semibold text-stone-900">{monthLabel(month)}</h2>
            </div>

            <div className="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard icon={Wallet} label="Raw stock cost" value={formatLKR(summary.cost)} hint={monthLabel(month)} />
                <StatCard icon={PackagePlus} label="Purchases" value={summary.entries} hint="stock entries this month" tone="blue" />
                <StatCard
                    icon={change > 0 ? TrendingUp : TrendingDown}
                    label={`vs ${monthLabel(shiftMonth(month, -1), 'short')}`}
                    value={`${change > 0 ? '+' : change < 0 ? '−' : ''}${formatLKR(Math.abs(change))}`}
                    hint={`${formatLKR(summary.previous_cost)} last month`}
                    tone={change > 0 ? 'amber' : 'green'}
                />
                <StatCard icon={CalendarRange} label={`${year} total`} value={formatLKR(summary.year_cost)} hint="raw stock cost this year" tone="gold" />
            </div>

            <div className="mb-6 grid gap-6 lg:grid-cols-5">
                <Panel title={`Month-wise cost · ${year}`} description="Click a month to see its purchases" padded={false} className="lg:col-span-2">
                    <table className="min-w-full text-sm">
                        <thead className="bg-stone-50 text-left text-xs font-semibold uppercase tracking-wider text-stone-500">
                            <tr>
                                <th className="px-4 py-2.5">Month</th>
                                <th className="px-4 py-2.5 text-right">Entries</th>
                                <th className="px-4 py-2.5 text-right">Cost</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-stone-100">
                            {months.map((m) => {
                                const selected = m.month === month;
                                return (
                                    <tr
                                        key={m.month}
                                        onClick={() => go(m.month)}
                                        className={`cursor-pointer ${selected ? 'bg-forest-50 font-semibold text-forest-900' : 'hover:bg-stone-50'}`}
                                        aria-selected={selected}
                                    >
                                        <td className="px-4 py-2">{formatDate(`${m.month}-01`, { month: 'long' })}</td>
                                        <td className="px-4 py-2 text-right tabular-nums text-stone-600">{m.entries || '—'}</td>
                                        <td className="px-4 py-2 text-right tabular-nums">
                                            <div className="flex items-center justify-end gap-3">
                                                <span className="hidden h-1.5 w-16 overflow-hidden rounded-full bg-stone-100 sm:block" aria-hidden="true">
                                                    <span className="block h-full rounded-full bg-forest-500" style={{ width: `${(m.cost / maxCost) * 100}%` }} />
                                                </span>
                                                <span className="w-28">{m.cost ? formatLKR(m.cost) : '—'}</span>
                                            </div>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                        <tfoot className="border-t-2 border-stone-200 font-semibold text-stone-900">
                            <tr>
                                <td className="px-4 py-2.5">Total</td>
                                <td className="px-4 py-2.5 text-right tabular-nums">{months.reduce((s, m) => s + m.entries, 0)}</td>
                                <td className="px-4 py-2.5 text-right tabular-nums">{formatLKR(summary.year_cost)}</td>
                            </tr>
                        </tfoot>
                    </table>
                </Panel>

                <Panel title={`By item · ${monthLabel(month)}`} description="Stock added this month" padded={false} className="lg:col-span-3">
                    {byItem.length ? (
                        <div className="overflow-x-auto">
                            <table className="min-w-full text-sm">
                                <thead className="bg-stone-50 text-left text-xs font-semibold uppercase tracking-wider text-stone-500">
                                    <tr>
                                        <th className="px-4 py-2.5">Item</th>
                                        <th className="px-4 py-2.5 text-right">Quantity added</th>
                                        <th className="px-4 py-2.5 text-right">Cost</th>
                                        <th className="px-4 py-2.5 text-right">Share</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-stone-100">
                                    {byItem.map((i) => (
                                        <tr key={i.id}>
                                            <td className="px-4 py-2.5 font-medium text-stone-900">{i.name}</td>
                                            <td className="px-4 py-2.5 text-right tabular-nums">
                                                {formatQty(i.quantity)} <span className="text-stone-500">{i.unit}</span>
                                            </td>
                                            <td className="px-4 py-2.5 text-right font-semibold tabular-nums">{formatLKR(i.cost)}</td>
                                            <td className="px-4 py-2.5 text-right tabular-nums text-stone-500">
                                                {summary.cost ? Math.round((i.cost / summary.cost) * 100) : 0}%
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    ) : (
                        <EmptyState icon={PackagePlus} title="No stock added this month" />
                    )}
                </Panel>
            </div>

            <Panel title={`Purchases · ${monthLabel(month)}`} padded={false}>
                {entries.data.length === 0 ? (
                    <EmptyState
                        icon={PackagePlus}
                        title="No purchases recorded"
                        action={
                            <button type="button" onClick={() => setAdding(true)} className="btn-primary">
                                <Plus className="h-4 w-4" /> Add stock
                            </button>
                        }
                    >
                        Raw stock bought in {monthLabel(month)} will be listed here.
                    </EmptyState>
                ) : (
                    <>
                        {/* Phones: one card per purchase. */}
                        <ul className="divide-y divide-stone-100 md:hidden">
                            {entries.data.map((e) => (
                                <li key={e.id} className="p-4">
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <p className="font-medium text-stone-900">{e.item?.name}</p>
                                            <p className="text-sm text-stone-600">
                                                {formatQty(e.quantity)} {e.item?.unit} · {formatDate(e.purchased_on)}
                                            </p>
                                            {(e.supplier || e.note) && (
                                                <p className="truncate text-xs text-stone-500">{[e.supplier, e.note].filter(Boolean).join(' · ')}</p>
                                            )}
                                        </div>
                                        <p className="shrink-0 font-semibold tabular-nums">{formatLKR(e.cost)}</p>
                                    </div>
                                </li>
                            ))}
                        </ul>

                        <div className="hidden overflow-x-auto md:block">
                            <table className="min-w-full divide-y divide-stone-200 text-sm">
                                <thead className="bg-stone-50 text-left text-xs font-semibold uppercase tracking-wider text-stone-500">
                                    <tr>
                                        <th className="px-4 py-3">Date</th>
                                        <th className="px-4 py-3">Item</th>
                                        <th className="px-4 py-3 text-right">Quantity</th>
                                        <th className="px-4 py-3 text-right">Cost</th>
                                        <th className="px-4 py-3">Supplier</th>
                                        <th className="px-4 py-3">Note</th>
                                        <th className="px-4 py-3">Added by</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-stone-100">
                                    {entries.data.map((e) => (
                                        <tr key={e.id}>
                                            <td className="whitespace-nowrap px-4 py-3 text-stone-600">{formatDate(e.purchased_on)}</td>
                                            <td className="px-4 py-3 font-medium text-stone-900">{e.item?.name}</td>
                                            <td className="whitespace-nowrap px-4 py-3 text-right tabular-nums">
                                                {formatQty(e.quantity)} <span className="text-stone-500">{e.item?.unit}</span>
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums">{formatLKR(e.cost)}</td>
                                            <td className="px-4 py-3 text-stone-600">{e.supplier || '—'}</td>
                                            <td className="max-w-xs truncate px-4 py-3 text-stone-600" title={e.note || undefined}>
                                                {e.note || '—'}
                                            </td>
                                            <td className="px-4 py-3 text-xs text-stone-500">{e.user?.name ?? '—'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </>
                )}
            </Panel>
            <Pagination links={entries.links} />

            <StockEntryModal show={adding} onClose={() => setAdding(false)} items={items} />
        </AdminLayout>
    );
}
