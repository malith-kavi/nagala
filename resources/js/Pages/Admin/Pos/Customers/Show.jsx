import DeleteButton from '@/Components/Admin/DeleteButton';
import Pagination from '@/Components/Admin/Pagination';
import SourceBadge from '@/Components/Admin/SourceBadge';
import StatusBadge from '@/Components/Admin/StatusBadge';
import { StatCard } from '@/Components/Admin/ui';
import { Avatar, InHouse } from '@/Components/Pos/CustomerBadges';
import CustomerFormModal from '@/Components/Pos/CustomerFormModal';
import PdfButton from '@/Components/Pos/PdfButton';
import PrintButton from '@/Components/Pos/PrintButton';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatDate, formatLKR } from '@/lib/format';
import { Link } from '@inertiajs/react';
import { ArrowLeft, BedDouble, CalendarClock, CalendarDays, IdCard, Mail, Moon, Pencil, Phone, Receipt, Wallet } from 'lucide-react';
import { useState } from 'react';
import { billDate } from '../Bills/Index';

const short = (d) => formatDate(d, { day: 'numeric', month: 'short', year: 'numeric' });

/** A customer's details, their stays (matched on phone or email) and their bills. */
export default function CustomerShow({ customer, bookings, bills, stats }) {
    const [editing, setEditing] = useState(false);
    const inHouse = bookings.some((b) => b.status === 'checked_in');

    return (
        <AdminLayout
            title={customer.name}
            actions={
                <button type="button" onClick={() => setEditing(true)} className="btn-secondary px-4 py-2">
                    <Pencil className="h-4 w-4" /> Edit
                </button>
            }
        >
            <Link href={route('admin.pos.customers.index')} className="mb-4 inline-flex items-center gap-1 text-sm text-forest-700 hover:underline">
                <ArrowLeft className="h-4 w-4" /> All customers
            </Link>

            <div className="grid gap-6 lg:grid-cols-[320px_1fr]">
                <aside className="space-y-4 lg:sticky lg:top-24 lg:self-start">
                    <section className="admin-panel p-5">
                        <div className="flex items-center gap-3">
                            <Avatar name={customer.name} size="h-14 w-14 text-lg" />
                            <div className="min-w-0">
                                <h2 className="truncate text-lg font-semibold text-stone-900">{customer.name}</h2>
                                <p className="text-xs text-stone-500">Customer since {short(customer.created_at)}</p>
                                {inHouse && (
                                    <p className="mt-1">
                                        <InHouse />
                                    </p>
                                )}
                            </div>
                        </div>
                        <dl className="mt-4 space-y-2.5 border-t border-stone-100 pt-4 text-sm">
                            <Detail icon={Phone} label="Phone">
                                {customer.phone ? (
                                    <a href={`tel:${customer.phone}`} className="text-forest-700 hover:underline">
                                        {customer.phone}
                                    </a>
                                ) : null}
                            </Detail>
                            <Detail icon={Mail} label="Email">
                                {customer.email ? (
                                    <a href={`mailto:${customer.email}`} className="break-all text-forest-700 hover:underline">
                                        {customer.email}
                                    </a>
                                ) : null}
                            </Detail>
                            <Detail icon={IdCard} label="NIC / passport">
                                {customer.id_number}
                            </Detail>
                        </dl>
                        {customer.notes && <p className="mt-4 whitespace-pre-line rounded-lg bg-cream-100 p-3 text-sm text-stone-700">{customer.notes}</p>}
                        <div className="mt-4 border-t border-stone-100 pt-3">
                            <DeleteButton
                                href={route('admin.pos.customers.destroy', customer.id)}
                                confirm={`Delete ${customer.name}? Their bills and bookings are kept.`}
                                label="Delete customer"
                            />
                        </div>
                    </section>
                </aside>

                <div className="min-w-0 space-y-6">
                    <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
                        <StatCard icon={Wallet} label="Total spent" value={formatLKR(stats.spent)} />
                        <StatCard
                            icon={BedDouble}
                            label="Stays"
                            value={stats.stays}
                            tone="blue"
                            hint={stats.upcoming ? `${stats.upcoming} upcoming` : undefined}
                        />
                        <StatCard icon={Moon} label="Nights" value={stats.nights} tone="gold" />
                        <StatCard icon={Receipt} label="Bills" value={stats.bills} tone="stone" />
                    </div>

                    <section className="admin-panel">
                        <header className="flex items-center gap-2 border-b border-stone-200 px-4 py-3">
                            <CalendarDays className="h-4 w-4 text-forest-700" />
                            <h2 className="font-semibold text-stone-900">Bookings</h2>
                            <span className="text-sm text-stone-500">({bookings.length})</span>
                        </header>
                        {bookings.length === 0 ? (
                            <p className="px-4 py-8 text-center text-sm text-stone-500">No bookings found for this customer&apos;s phone number or email.</p>
                        ) : (
                            <ul className="divide-y divide-stone-100">
                                {bookings.map((b) => (
                                    <li key={b.id}>
                                        <Link
                                            href={
                                                ['checked_in', 'checked_out'].includes(b.status)
                                                    ? route('admin.pos.folio.show', b.id)
                                                    : route('admin.bookings.show', b.id)
                                            }
                                            className="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 hover:bg-stone-50"
                                        >
                                            <div className="min-w-0 flex-1">
                                                <p className="flex items-center gap-2 font-medium text-stone-900">
                                                    <span className="truncate">{b.cottage?.name ?? 'Cottage removed'}</span>
                                                    {b.source === 'booking_com' && <SourceBadge source={b.source} />}
                                                </p>
                                                <p className="flex items-center gap-1.5 text-xs text-stone-500">
                                                    <CalendarClock className="h-3 w-3" />
                                                    {short(b.check_in)} → {short(b.check_out)} · {b.nights} {b.nights === 1 ? 'night' : 'nights'} · {b.guests}{' '}
                                                    {b.guests === 1 ? 'guest' : 'guests'} · <span className="font-mono">{b.reference}</span>
                                                </p>
                                            </div>
                                            <span className="text-sm font-semibold tabular-nums text-stone-900">{formatLKR(b.total_price)}</span>
                                            <StatusBadge status={b.status} />
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    <section className="overflow-x-auto admin-panel">
                        <header className="flex items-center gap-2 border-b border-stone-200 px-4 py-3">
                            <Receipt className="h-4 w-4 text-forest-700" />
                            <h2 className="font-semibold text-stone-900">Bills</h2>
                            <span className="text-sm text-stone-500">({bills.total})</span>
                        </header>
                        <table className="min-w-full divide-y divide-stone-200 text-sm">
                            <thead className="bg-stone-50 text-left text-xs font-semibold uppercase tracking-wider text-stone-500">
                                <tr>
                                    <th className="px-4 py-3">Bill</th>
                                    <th className="px-4 py-3">Date</th>
                                    <th className="px-4 py-3">For</th>
                                    <th className="px-4 py-3 text-right">Total</th>
                                    <th className="px-4 py-3">Status</th>
                                    <th className="w-12 px-2 py-3">
                                        <span className="sr-only">Print</span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-stone-100">
                                {bills.data.map((b) => (
                                    <tr key={b.id} className="hover:bg-stone-50">
                                        <td className="px-4 py-3 font-mono text-xs">
                                            <Link href={route('admin.pos.bills.show', b.id)} className="text-forest-700 hover:underline">
                                                {b.number}
                                            </Link>
                                        </td>
                                        <td className="px-4 py-3">{billDate(b.created_at)}</td>
                                        <td className="px-4 py-3 text-stone-600">
                                            {b.type === 'room' ? 'Room bill' : 'Food & drinks'}
                                            {b.booking && <span className="ml-1 font-mono text-xs text-stone-400">{b.booking.reference}</span>}
                                        </td>
                                        <td className="px-4 py-3 text-right tabular-nums">{formatLKR(b.total)}</td>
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
                                        <td colSpan="6" className="px-4 py-8 text-center text-stone-500">
                                            No bills yet.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                        <div className="px-4 pb-4">
                            <Pagination links={bills.links} />
                        </div>
                    </section>
                </div>
            </div>

            <CustomerFormModal show={editing} onClose={() => setEditing(false)} customer={customer} />
        </AdminLayout>
    );
}

function Detail({ icon: Icon, label, children }) {
    return (
        <div className="flex items-start gap-2.5">
            <Icon className="mt-0.5 h-4 w-4 shrink-0 text-stone-400" />
            <div className="min-w-0">
                <dt className="text-[11px] uppercase tracking-wide text-stone-400">{label}</dt>
                <dd className="text-stone-800">{children || <span className="text-stone-400">—</span>}</dd>
            </div>
        </div>
    );
}
