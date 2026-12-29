import Pagination from '@/Components/Admin/Pagination';
import StatusBadge from '@/Components/Admin/StatusBadge';
import PdfButton from '@/Components/Pos/PdfButton';
import PrintButton from '@/Components/Pos/PrintButton';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatLKR } from '@/lib/format';
import { Link, router } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
import { useState } from 'react';

export const billDate = (value) => new Date(value).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });

export default function BillsIndex({ bills, filters, statuses }) {
    const [search, setSearch] = useState(filters.search ?? '');
    const apply = (changes) =>
        router.get(route('admin.pos.bills.index'), { ...filters, ...changes }, { preserveState: true, preserveScroll: true, replace: true });

    return (
        <AdminLayout
            title="Bills"
            actions={
                <Link href={route('admin.pos.sale')} className="btn-primary px-4 py-2">
                    <Plus className="h-4 w-4" /> New sale
                </Link>
            }
        >
            <div className="mb-5 flex flex-wrap items-center gap-3">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        apply({ search: search || undefined });
                    }}
                    className="relative"
                >
                    <Search className="absolute left-3 top-2.5 h-4 w-4 text-stone-400" />
                    <input className="input w-64 pl-9" placeholder="Bill no., customer, guest…" value={search} onChange={(e) => setSearch(e.target.value)} />
                </form>
                <select className="input w-40" value={filters.type ?? ''} onChange={(e) => apply({ type: e.target.value || undefined })}>
                    <option value="">All bills</option>
                    <option value="restaurant">Restaurant</option>
                    <option value="room">Room invoices</option>
                </select>
                <select className="input w-40 capitalize" value={filters.status ?? ''} onChange={(e) => apply({ status: e.target.value || undefined })}>
                    <option value="">All statuses</option>
                    {statuses.map((s) => (
                        <option key={s} value={s}>
                            {s === 'charged' ? 'on room' : s}
                        </option>
                    ))}
                </select>
                <label className="flex items-center gap-2 text-sm text-stone-600">
                    From
                    <input type="date" className="input w-40" value={filters.from ?? ''} onChange={(e) => apply({ from: e.target.value || undefined })} />
                </label>
                <label className="flex items-center gap-2 text-sm text-stone-600">
                    To
                    <input type="date" className="input w-40" value={filters.to ?? ''} onChange={(e) => apply({ to: e.target.value || undefined })} />
                </label>
            </div>

            <div className="overflow-x-auto admin-panel">
                <table className="min-w-full divide-y divide-stone-200 text-sm">
                    <thead className="bg-stone-50 text-left text-xs font-semibold uppercase tracking-wider text-stone-500">
                        <tr>
                            <th className="px-4 py-3">Bill</th>
                            <th className="px-4 py-3">Date</th>
                            <th className="px-4 py-3">Customer / guest</th>
                            <th className="px-4 py-3">Cashier</th>
                            <th className="px-4 py-3 text-right">Total</th>
                            <th className="px-4 py-3">Status</th>
                            <th className="w-12 px-2 py-3">
                                <span className="sr-only">Print / PDF</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-stone-100">
                        {bills.data.map((b) => (
                            <tr key={b.id} className="cursor-pointer hover:bg-stone-50" onClick={() => router.visit(route('admin.pos.bills.show', b.id))}>
                                <td className="px-4 py-3 font-mono text-xs">
                                    <Link href={route('admin.pos.bills.show', b.id)} className="text-forest-700 hover:underline">
                                        {b.number}
                                    </Link>
                                </td>
                                <td className="whitespace-nowrap px-4 py-3">{billDate(b.created_at)}</td>
                                <td className="px-4 py-3">
                                    {b.booking ? (
                                        <>
                                            {b.booking.name} <span className="text-xs text-stone-500">{b.booking.reference}</span>
                                        </>
                                    ) : (
                                        (b.customer?.name ?? <span className="text-stone-400">Walk-in</span>)
                                    )}
                                </td>
                                <td className="px-4 py-3 text-stone-600">{b.user?.name}</td>
                                <td
                                    className={`whitespace-nowrap px-4 py-3 text-right font-medium ${b.status === 'void' ? 'text-stone-400 line-through' : ''}`}
                                >
                                    {formatLKR(b.total)}
                                </td>
                                <td className="px-4 py-3">
                                    <StatusBadge status={b.status} />
                                </td>
                                <td className="px-2 py-2 text-right">
                                    <span className="inline-flex">
                                        <PrintButton iconOnly href={route('admin.pos.bills.print', b.id)} label={`Print ${b.number}`} />
                                        <PdfButton iconOnly href={route('admin.pos.bills.pdf', b.id)} label={`PDF of ${b.number}`} />
                                    </span>
                                </td>
                            </tr>
                        ))}
                        {bills.data.length === 0 && (
                            <tr>
                                <td colSpan="7" className="px-4 py-10 text-center text-stone-500">
                                    No bills found.
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
            <Pagination links={bills.links} />
        </AdminLayout>
    );
}
