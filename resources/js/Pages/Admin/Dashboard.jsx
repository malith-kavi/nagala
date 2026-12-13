import { EmptyState, StatCard } from '@/Components/Admin/ui';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatDate, formatLKR } from '@/lib/format';
import { Link, router } from '@inertiajs/react';
import { BedDouble, CalendarCheck, CalendarClock, CalendarDays, Check, Inbox, Mail, Plus, Receipt, ShoppingCart, Wallet, X } from 'lucide-react';

const setStatus = (booking, status) =>
    router.patch(route('admin.bookings.status', booking.id), { status, notify: true }, { preserveScroll: true });

export default function Dashboard({ stats, pendingBookings, upcomingBookings, recentMessages }) {
    return (
        <AdminLayout title="Dashboard">
            <div className="mb-6 flex flex-wrap gap-2">
                <Link href={route('admin.pos.sale')} className="btn-primary px-4 py-2">
                    <ShoppingCart className="h-4 w-4" /> New sale
                </Link>
                <Link href={route('admin.pos.sale', { tab: 'booking' })} className="btn-secondary px-4 py-2">
                    <Plus className="h-4 w-4" /> Walk-in booking
                </Link>
                <Link href={route('admin.pos.rooms.index')} className="btn-secondary px-4 py-2">
                    <BedDouble className="h-4 w-4" /> Rooms
                </Link>
            </div>

            <h2 className="mb-3 text-xs font-semibold uppercase tracking-wider text-stone-500">Today</h2>
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <StatCard icon={BedDouble} label="Checked in" value={stats.staying} href={route('admin.pos.rooms.index')} />
                <StatCard icon={CalendarCheck} label="Arriving today" value={stats.arrivals_today ?? 0} tone="amber" href={route('admin.pos.rooms.index')} />
                <StatCard icon={Receipt} label="Restaurant sales" value={formatLKR(stats.pos_today)} tone="gold" href={route('admin.pos.reports')} />
                <StatCard icon={CalendarClock} label="Pending requests" value={stats.pending} tone="amber" href={route('admin.bookings.index', { status: 'pending' })} />
            </div>

            <h2 className="mb-3 mt-8 text-xs font-semibold uppercase tracking-wider text-stone-500">Overview</h2>
            <div className="grid gap-4 sm:grid-cols-3">
                <StatCard icon={CalendarDays} label="Upcoming confirmed" value={stats.upcoming} href={route('admin.bookings.index', { status: 'confirmed', when: 'upcoming' })} />
                <StatCard icon={Wallet} label="Room bookings this month" value={formatLKR(stats.revenue_month)} tone="stone" />
                <StatCard icon={Mail} label="Unread messages" value={stats.unread_messages} tone="blue" href={route('admin.messages.index')} />
            </div>

            <div className="mt-8 grid gap-8 xl:grid-cols-2">
                <section className="admin-panel p-5">
                    <h2 className="font-semibold text-stone-900">Pending booking requests</h2>
                    {pendingBookings.length === 0 ? (
                        <EmptyState icon={Check} title="All caught up">No booking requests waiting.</EmptyState>
                    ) : (
                        <ul className="mt-3 divide-y divide-stone-100">
                            {pendingBookings.map((b) => (
                                <li key={b.id} className="flex items-center gap-3 py-3">
                                    <Link href={route('admin.bookings.show', b.id)} className="min-w-0 flex-1">
                                        <p className="truncate text-sm font-medium text-stone-900">
                                            {b.name} · {b.cottage?.name}
                                        </p>
                                        <p className="text-xs text-stone-500">
                                            {formatDate(b.check_in)} → {formatDate(b.check_out)} · {b.guests} guests · {formatLKR(b.total_price)}
                                        </p>
                                    </Link>
                                    <button onClick={() => setStatus(b, 'confirmed')} className="rounded-lg bg-green-600 p-2 text-white hover:bg-green-700" title="Confirm" aria-label="Confirm">
                                        <Check className="h-4 w-4" />
                                    </button>
                                    <button
                                        onClick={() => window.confirm('Cancel this booking?') && setStatus(b, 'cancelled')}
                                        className="rounded-lg bg-stone-200 p-2 text-stone-700 hover:bg-stone-300"
                                        title="Cancel"
                                        aria-label="Cancel"
                                    >
                                        <X className="h-4 w-4" />
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="admin-panel p-5">
                    <h2 className="font-semibold text-stone-900">Upcoming arrivals</h2>
                    {upcomingBookings.length === 0 ? (
                        <EmptyState icon={CalendarDays}>No confirmed arrivals coming up.</EmptyState>
                    ) : (
                        <ul className="mt-3 divide-y divide-stone-100">
                            {upcomingBookings.map((b) => (
                                <li key={b.id}>
                                    <Link href={route('admin.bookings.show', b.id)} className="flex items-center justify-between gap-3 py-3">
                                        <span>
                                            <span className="block text-sm font-medium text-stone-900">{b.name}</span>
                                            <span className="text-xs text-stone-500">
                                                {b.cottage?.name} · {b.nights} night{b.nights > 1 ? 's' : ''}
                                            </span>
                                        </span>
                                        <span className="text-right text-sm font-medium text-forest-700">{formatDate(b.check_in)}</span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section className="admin-panel p-5 xl:col-span-2">
                    <div className="flex items-center justify-between">
                        <h2 className="font-semibold text-stone-900">Recent messages</h2>
                        <Link href={route('admin.messages.index')} className="text-sm text-forest-700 hover:underline">
                            View all
                        </Link>
                    </div>
                    {recentMessages.length === 0 ? (
                        <EmptyState icon={Inbox}>No messages yet.</EmptyState>
                    ) : (
                        <ul className="mt-3 divide-y divide-stone-100">
                            {recentMessages.map((m) => (
                                <li key={m.id} className="py-3">
                                    <p className="text-sm">
                                        <span className={`font-medium ${m.read_at ? 'text-stone-700' : 'text-stone-900'}`}>{m.name}</span>
                                        {!m.read_at && <span className="ml-2 rounded bg-sky-100 px-1.5 text-xs text-sky-700">new</span>}
                                        <span className="ml-2 text-xs text-stone-500">{formatDate(m.created_at)}</span>
                                    </p>
                                    <p className="truncate text-sm text-stone-600">{m.subject ? `${m.subject} — ` : ''}{m.message}</p>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </AdminLayout>
    );
}
