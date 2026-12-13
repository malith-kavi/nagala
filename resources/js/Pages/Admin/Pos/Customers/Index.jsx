import Pagination from '@/Components/Admin/Pagination';
import CustomerFormModal from '@/Components/Pos/CustomerFormModal';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatDate, formatLKR } from '@/lib/format';
import { Link, router } from '@inertiajs/react';
import { BedDouble, ChevronRight, IdCard, Mail, Phone, Plus, Receipt, Search, Users } from 'lucide-react';
import { useState } from 'react';

export const initials = (name) =>
    String(name || '?')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0].toUpperCase())
        .join('');

export function Avatar({ name, size = 'h-10 w-10 text-sm' }) {
    return (
        <span className={`flex shrink-0 items-center justify-center rounded-full bg-forest-100 font-semibold text-forest-800 ${size}`} aria-hidden="true">
            {initials(name)}
        </span>
    );
}

export default function CustomersIndex({ customers, filters, totals }) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [adding, setAdding] = useState(false);
    const open = (c) => router.visit(route('admin.pos.customers.show', c.id));

    return (
        <AdminLayout
            title="Customers"
            actions={
                <button type="button" onClick={() => setAdding(true)} className="btn-primary px-4 py-2">
                    <Plus className="h-4 w-4" /> New customer
                </button>
            }
        >
            <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get(route('admin.pos.customers.index'), { search: search || undefined }, { preserveState: true, replace: true });
                    }}
                    className="relative w-full sm:w-80"
                >
                    <Search className="absolute left-3 top-2.5 h-4 w-4 text-stone-400" />
                    <input className="input pl-9" placeholder="Name, phone, email, ID…" value={search} onChange={(e) => setSearch(e.target.value)} />
                </form>
                <p className="flex items-center gap-2 text-sm text-stone-500">
                    <Users className="h-4 w-4" /> {totals.customers} customers
                    {totals.new_this_month > 0 && <span className="text-forest-700">· {totals.new_this_month} new this month</span>}
                </p>
            </div>

            {/* Phones: one card per customer. */}
            <ul className="space-y-2 md:hidden">
                {customers.data.map((c) => (
                    <li key={c.id}>
                        <Link href={route('admin.pos.customers.show', c.id)} className="admin-panel flex items-center gap-3 p-3">
                            <Avatar name={c.name} />
                            <div className="min-w-0 flex-1">
                                <p className="flex items-center gap-2 font-medium text-stone-900">
                                    <span className="truncate">{c.name}</span>
                                    {c.in_house && <InHouse />}
                                </p>
                                <p className="truncate text-xs text-stone-500">{[c.phone, c.email].filter(Boolean).join(' · ') || 'No contact details'}</p>
                                <p className="mt-1 flex gap-3 text-xs text-stone-600">
                                    <span>{c.stays_count} stays</span>
                                    <span>{c.bills_count} bills</span>
                                    <span className="font-semibold">{formatLKR(c.spent)}</span>
                                </p>
                            </div>
                            <ChevronRight className="h-4 w-4 shrink-0 text-stone-400" />
                        </Link>
                    </li>
                ))}
            </ul>

            <div className="hidden overflow-x-auto admin-panel md:block">
                <table className="min-w-full divide-y divide-stone-200 text-sm">
                    <thead className="bg-stone-50 text-left text-xs font-semibold uppercase tracking-wider text-stone-500">
                        <tr>
                            <th className="px-4 py-3">Customer</th>
                            <th className="px-4 py-3">Contact</th>
                            <th className="px-4 py-3 text-right">Stays</th>
                            <th className="px-4 py-3 text-right">Bills</th>
                            <th className="px-4 py-3 text-right">Spent</th>
                            <th className="px-4 py-3">Last bill</th>
                            <th className="w-8 px-2" />
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-stone-100">
                        {customers.data.map((c) => (
                            <tr key={c.id} className="cursor-pointer hover:bg-stone-50" onClick={() => open(c)}>
                                <td className="px-4 py-3">
                                    <div className="flex items-center gap-3">
                                        <Avatar name={c.name} size="h-9 w-9 text-xs" />
                                        <div className="min-w-0">
                                            <Link
                                                href={route('admin.pos.customers.show', c.id)}
                                                className="flex items-center gap-2 font-medium text-stone-900 hover:text-forest-700"
                                                onClick={(e) => e.stopPropagation()}
                                            >
                                                {c.name}
                                                {c.in_house && <InHouse />}
                                            </Link>
                                            {c.id_number && (
                                                <span className="flex items-center gap-1 text-xs text-stone-500">
                                                    <IdCard className="h-3 w-3" /> {c.id_number}
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                </td>
                                <td className="px-4 py-3 text-xs text-stone-600">
                                    {c.phone && (
                                        <span className="flex items-center gap-1.5">
                                            <Phone className="h-3 w-3 text-stone-400" /> {c.phone}
                                        </span>
                                    )}
                                    {c.email && (
                                        <span className="flex items-center gap-1.5">
                                            <Mail className="h-3 w-3 text-stone-400" /> {c.email}
                                        </span>
                                    )}
                                    {!c.phone && !c.email && <span className="text-stone-400">—</span>}
                                </td>
                                <td className="px-4 py-3 text-right tabular-nums">
                                    <span className="inline-flex items-center gap-1">
                                        <BedDouble className="h-3.5 w-3.5 text-stone-400" /> {c.stays_count}
                                    </span>
                                </td>
                                <td className="px-4 py-3 text-right tabular-nums">
                                    <span className="inline-flex items-center gap-1">
                                        <Receipt className="h-3.5 w-3.5 text-stone-400" /> {c.bills_count}
                                    </span>
                                </td>
                                <td className="px-4 py-3 text-right font-semibold tabular-nums">{formatLKR(c.spent)}</td>
                                <td className="px-4 py-3 text-stone-600">{c.last_bill_at ? formatDate(c.last_bill_at) : '—'}</td>
                                <td className="px-2 text-stone-400">
                                    <ChevronRight className="h-4 w-4" />
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            {customers.data.length === 0 && (
                <div className="admin-panel p-10 text-center text-sm text-stone-500 md:mt-0 md:rounded-t-none">
                    {filters.search ? 'No customers match that search.' : 'No customers yet.'}{' '}
                    <button type="button" onClick={() => setAdding(true)} className="font-medium text-forest-700 hover:underline">
                        Add one
                    </button>
                </div>
            )}
            <Pagination links={customers.links} />

            <CustomerFormModal show={adding} onClose={() => setAdding(false)} />
        </AdminLayout>
    );
}

export function InHouse() {
    return <span className="rounded-full bg-red-100 px-2 py-0.5 text-[10px] font-semibold uppercase text-red-700">In house</span>;
}
