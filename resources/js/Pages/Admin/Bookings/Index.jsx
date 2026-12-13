import Pagination from '@/Components/Admin/Pagination';
import SourceBadge from '@/Components/Admin/SourceBadge';
import StatusBadge from '@/Components/Admin/StatusBadge';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatDate, formatLKR } from '@/lib/format';
import { Link, router } from '@inertiajs/react';
import { CalendarDays, Search } from 'lucide-react';
import { EmptyState } from '@/Components/Admin/ui';
import { useState } from 'react';

export default function BookingsIndex({ bookings, filters, statuses, sources = ['local', 'booking_com'] }) {
    const [search, setSearch] = useState(filters.search ?? '');

    const apply = (changes) =>
        router.get(route('admin.bookings.index'), { ...filters, ...changes }, { preserveState: true, preserveScroll: true, replace: true });

    return (
        <AdminLayout title="Bookings">
            <div className="mb-5 flex flex-wrap items-center gap-3">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        apply({ search: search || undefined });
                    }}
                    className="relative"
                >
                    <Search className="absolute left-3 top-2.5 h-4 w-4 text-stone-400" />
                    <input className="input w-64 pl-9" placeholder="Name, phone, ref, Booking.com ref…" value={search} onChange={(e) => setSearch(e.target.value)} />
                </form>
                <select className="input w-40 capitalize" value={filters.status ?? ''} onChange={(e) => apply({ status: e.target.value || undefined })}>
                    <option value="">All statuses</option>
                    {statuses.map((s) => (
                        <option key={s} value={s}>
                            {s.replace("_", " ")}
                        </option>
                    ))}
                </select>
                <select className="input w-40" value={filters.source ?? ''} onChange={(e) => apply({ source: e.target.value || undefined })} aria-label="Source">
                    <option value="">All sources</option>
                    {sources.map((s) => (
                        <option key={s} value={s}>
                            {s === 'booking_com' ? 'Booking.com' : 'Local'}
                        </option>
                    ))}
                </select>
                <select className="input w-40" value={filters.when ?? ''} onChange={(e) => apply({ when: e.target.value || undefined })}>
                    <option value="">Any dates</option>
                    <option value="upcoming">Upcoming / current</option>
                    <option value="past">Past</option>
                </select>
            </div>

            <div className="admin-panel overflow-x-auto">
                <table className="admin-table">
                    <thead>
                        <tr>
                            <th>Ref</th>
                            <th>Guest</th>
                            <th>Cottage</th>
                            <th>Dates</th>
                            <th>Guests</th>
                            <th>Source</th>
                            <th className="num">Total</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        {bookings.data.map((b) => (
                            <tr key={b.id} className="cursor-pointer" onClick={() => router.visit(route('admin.bookings.show', b.id))}>
                                <td className="px-4 py-3 font-mono text-xs">
                                    <Link href={route('admin.bookings.show', b.id)} className="text-forest-700 hover:underline">
                                        {b.reference}
                                    </Link>
                                </td>
                                <td className="px-4 py-3">
                                    <span className="block font-medium text-stone-900">{b.name}</span>
                                    <span className="text-xs text-stone-500">{b.phone}</span>
                                </td>
                                <td className="px-4 py-3">
                                    {b.cottage?.name}
                                    {b.package && <span className="block text-xs text-stone-500">{b.package.name}</span>}
                                </td>
                                <td className="whitespace-nowrap px-4 py-3">
                                    {formatDate(b.check_in, { day: 'numeric', month: 'short' })} → {formatDate(b.check_out)}
                                </td>
                                <td className="px-4 py-3">{b.guests}</td>
                                <td className="px-4 py-3">
                                    <SourceBadge source={b.source} reference={b.external_reference} />
                                    {b.external_reference && <span className="mt-0.5 block font-mono text-[11px] text-stone-500">{b.external_reference}</span>}
                                </td>
                                <td className="num whitespace-nowrap px-4 py-3 font-medium">{formatLKR(b.total_price)}</td>
                                <td className="px-4 py-3">
                                    <StatusBadge status={b.status} />
                                </td>
                            </tr>
                        ))}
                        {bookings.data.length === 0 && (
                            <tr>
                                <td colSpan={8}>
                                    <EmptyState icon={CalendarDays} title="No bookings found">
                                        Try a different search or filter.
                                    </EmptyState>
                                </td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
            <Pagination links={bookings.links} />
        </AdminLayout>
    );
}
