import SourceBadge from '@/Components/Admin/SourceBadge';
import { StatCard } from '@/Components/Admin/ui';
import Modal from '@/Components/Modal';
import { CheckInModal } from '@/Components/Pos/CheckInModal';
import WalkInForm from '@/Components/Pos/WalkInForm';
import { ROOM_STATUS, StatusChip, StatusLegend, UnitDots, roomStatus, stayStatus } from '@/Components/Pos/roomStatus';
import AdminLayout from '@/Layouts/AdminLayout';
import { addDays, formatDate } from '@/lib/format';
import { Link, router } from '@inertiajs/react';
import { BedDouble, CalendarCheck, CalendarDays, ChevronLeft, ChevronRight, DoorOpen, LogIn, LogOut, Plus, Receipt, Users } from 'lucide-react';
import { useState } from 'react';

const short = (d) => formatDate(d, { day: 'numeric', month: 'short' });
const long = (d) => formatDate(d, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });

/** The cottages on one night, picked from a calendar strip: who is in, arriving and leaving, colour-coded by state. */
export default function Rooms({ cottages, date, today, days, customers, methods }) {
    // { cottage_id?, check_in } for the walk-in form, or null when it is closed.
    const [walkIn, setWalkIn] = useState(null);
    // The stay being checked in, for the check-in box.
    const [checkingIn, setCheckingIn] = useState(null);
    const isToday = date === today;
    const isPast = date < today;

    const go = (d) =>
        router.get(route('admin.pos.rooms.index'), d === today ? {} : { date: d }, {
            preserveScroll: true,
            preserveState: true,
            replace: true,
            // Only the night's data changes; the customer list and settings stay as they are.
            only: ['cottages', 'date', 'days'],
        });

    const totals = cottages.reduce(
        (t, c) => ({
            free: t.free + c.free,
            reserved: t.reserved + c.reserved,
            booked: t.booked + c.booked,
            arriving: t.arriving + c.stays.filter((b) => b.status !== 'checked_in' && (b.check_in === date || (isToday && b.check_in < today))).length,
            leaving: t.leaving + c.leaving.length,
        }),
        { free: 0, reserved: 0, booked: 0, arriving: 0, leaving: 0 },
    );

    const openWalkIn = (cottageId) => setWalkIn({ cottage_id: cottageId, check_in: isPast ? today : date });
    const checkIn = (b) => setCheckingIn({ id: b.id, name: b.name, ...b.checkin });

    return (
        <AdminLayout
            title="Rooms"
            actions={
                <button type="button" onClick={() => openWalkIn()} className="btn-primary px-4 py-2">
                    <Plus className="h-4 w-4" /> Walk-in
                </button>
            }
        >
            <DateStrip date={date} today={today} days={days} onPick={go} />

            <div className="mb-4 mt-5 flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-lg font-semibold text-stone-900">
                    {isToday ? 'Tonight' : long(date)}
                    {isToday && <span className="ml-2 text-sm font-normal text-stone-500">{long(date)}</span>}
                </h2>
                <StatusLegend />
            </div>

            <div className="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-5">
                <StatCard icon={DoorOpen} label="Available" value={totals.free} tone="green" />
                <StatCard icon={CalendarCheck} label="Reserved" value={totals.reserved} tone="amber" />
                <StatCard icon={Users} label="Booked" value={totals.booked} tone="red" />
                <StatCard icon={LogIn} label="Arriving" value={totals.arriving} tone="blue" />
                <StatCard icon={LogOut} label="Leaving" value={totals.leaving} tone="stone" />
            </div>

            <div className="grid gap-4 md:grid-cols-2 2xl:grid-cols-3">
                {cottages.map((c) => {
                    const status = roomStatus(c);
                    return (
                        <section key={c.id} className={`admin-panel flex flex-col border-l-4 ${ROOM_STATUS[status].edge}`}>
                            <header className="flex items-start justify-between gap-3 px-4 pb-2 pt-3">
                                <div className="min-w-0">
                                    <h3 className="flex items-center gap-2 font-semibold text-stone-900">
                                        <BedDouble className="h-4 w-4 shrink-0 text-forest-700" />
                                        <span className="truncate">{c.name}</span>
                                    </h3>
                                    <p className="mt-0.5 flex items-center gap-3 text-xs text-stone-500">
                                        <span>Sleeps {c.max_guests}</span>
                                        <UnitDots units={c.units} free={c.free} reserved={c.reserved} booked={c.booked} />
                                        {!c.is_active && <span className="rounded bg-stone-200 px-1.5 text-[10px] text-stone-600">hidden on website</span>}
                                    </p>
                                </div>
                                <StatusChip status={status}>{status === 'available' && c.units > 1 ? `${c.free} of ${c.units} free` : undefined}</StatusChip>
                            </header>

                            <ul className="flex-1 divide-y divide-stone-100 border-t border-stone-100">
                                {c.stays.map((b) => (
                                    <Stay key={b.id} b={b} date={date} today={today}>
                                        {b.status === 'checked_in' ? (
                                            <>
                                                <Link href={route('admin.pos.folio.show', b.id)} className="btn-secondary btn-sm">
                                                    <Receipt className="h-3.5 w-3.5" /> Bill
                                                </Link>
                                                {b.check_out <= today && (
                                                    <Link href={route('admin.pos.folio.show', b.id)} className="btn-primary btn-sm">
                                                        <LogOut className="h-3.5 w-3.5" /> Check out
                                                    </Link>
                                                )}
                                            </>
                                        ) : isToday && b.status === 'confirmed' && b.check_in <= today ? (
                                            <button type="button" onClick={() => checkIn(b)} className="btn-primary btn-sm">
                                                <LogIn className="h-3.5 w-3.5" /> Check in
                                            </button>
                                        ) : (
                                            <Link href={route('admin.bookings.show', b.id)} className="text-xs font-medium text-forest-700 hover:underline">
                                                View
                                            </Link>
                                        )}
                                    </Stay>
                                ))}
                                {c.leaving.map((b) => (
                                    <Stay key={`out-${b.id}`} b={b} date={date} today={today} leaving>
                                        {b.status === 'checked_in' && (
                                            <Link href={route('admin.pos.folio.show', b.id)} className="btn-primary btn-sm">
                                                <LogOut className="h-3.5 w-3.5" /> Check out
                                            </Link>
                                        )}
                                    </Stay>
                                ))}
                                {c.stays.length === 0 && c.leaving.length === 0 && (
                                    <li className="px-4 py-3 text-sm text-stone-400">No one booked for this night.</li>
                                )}
                            </ul>

                            {c.free > 0 && !isPast && (
                                <button
                                    type="button"
                                    onClick={() => openWalkIn(c.id)}
                                    className="flex items-center justify-center gap-1.5 rounded-b-xl border-t border-stone-100 py-2.5 text-sm font-medium text-forest-700 transition hover:bg-forest-50"
                                >
                                    <Plus className="h-4 w-4" /> Book for {isToday ? 'tonight' : short(date)}
                                </button>
                            )}
                        </section>
                    );
                })}
            </div>

            <Modal show={!!walkIn} onClose={() => setWalkIn(null)} maxWidth="2xl">
                {walkIn && (
                    <div className="p-4 sm:p-6">
                        <WalkInForm
                            key={`${walkIn.cottage_id}-${walkIn.check_in}`}
                            cottages={cottages}
                            today={today}
                            customers={customers}
                            methods={methods}
                            freeLabel={walkIn.check_in === today ? 'free tonight' : `free on ${short(walkIn.check_in)}`}
                            initial={{ cottage_id: walkIn.cottage_id, check_in: walkIn.check_in, check_out: addDays(walkIn.check_in, 1) }}
                            onDone={() => setWalkIn(null)}
                            onCancel={() => setWalkIn(null)}
                        />
                    </div>
                )}
            </Modal>

            <CheckInModal stay={checkingIn} methods={methods} onClose={() => setCheckingIn(null)} />
        </AdminLayout>
    );
}

/**
 * Two weeks of nights around the chosen one, each with a bar of free / reserved / booked units,
 * plus arrows to move a week and a calendar to jump to any date.
 */
function DateStrip({ date, today, days, onPick }) {
    return (
        <div className="admin-panel p-3">
            <div className="mb-2 flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    onClick={() => onPick(addDays(date, -7))}
                    className="rounded-lg p-2 text-stone-600 hover:bg-stone-100"
                    aria-label="A week earlier"
                >
                    <ChevronLeft className="h-4 w-4" />
                </button>
                <button
                    type="button"
                    onClick={() => onPick(addDays(date, 7))}
                    className="rounded-lg p-2 text-stone-600 hover:bg-stone-100"
                    aria-label="A week later"
                >
                    <ChevronRight className="h-4 w-4" />
                </button>
                <span className="text-sm font-semibold text-stone-800">{formatDate(date, { month: 'long', year: 'numeric' })}</span>
                <div className="ml-auto flex items-center gap-2">
                    {date !== today && (
                        <button type="button" onClick={() => onPick(today)} className="btn-secondary btn-sm">
                            Today
                        </button>
                    )}
                    <label className="relative flex items-center">
                        <CalendarDays className="pointer-events-none absolute left-2.5 h-4 w-4 text-stone-400" />
                        <input
                            type="date"
                            className="input py-1.5 pl-8 text-sm"
                            value={date}
                            onChange={(e) => e.target.value && onPick(e.target.value)}
                            aria-label="Pick a date"
                        />
                    </label>
                </div>
            </div>
            <div className="scrollbar-none -mx-1 flex gap-1.5 overflow-x-auto px-1 pb-1">
                {days.map((d) => {
                    const total = d.free + d.reserved + d.booked || 1;
                    const selected = d.date === date;
                    return (
                        <button
                            key={d.date}
                            type="button"
                            onClick={() => onPick(d.date)}
                            aria-pressed={selected}
                            aria-label={`${long(d.date)}: ${d.free} available, ${d.reserved} reserved, ${d.booked} booked`}
                            className={`flex min-w-[60px] flex-1 flex-col items-center rounded-lg px-1.5 pb-1.5 pt-1 text-center transition ${
                                selected
                                    ? 'bg-forest-700 text-white shadow-sm'
                                    : d.date < today
                                      ? 'text-stone-400 hover:bg-stone-50'
                                      : 'text-stone-700 hover:bg-stone-100'
                            }`}
                        >
                            <span className="text-[11px] font-medium uppercase">{formatDate(d.date, { weekday: 'short' })}</span>
                            <span className="text-lg font-bold leading-tight">{Number(d.date.slice(8))}</span>
                            <span className={`text-[10px] ${selected ? 'text-forest-100' : 'text-stone-500'}`}>
                                {d.date === today ? 'today' : `${d.free} free`}
                            </span>
                            <span className="mt-1 flex h-1.5 w-full overflow-hidden rounded-full bg-stone-200" aria-hidden="true">
                                <span className={ROOM_STATUS.booked.dot} style={{ width: `${(d.booked / total) * 100}%` }} />
                                <span className={ROOM_STATUS.reserved.dot} style={{ width: `${(d.reserved / total) * 100}%` }} />
                                <span className={ROOM_STATUS.available.dot} style={{ width: `${(d.free / total) * 100}%` }} />
                            </span>
                        </button>
                    );
                })}
            </div>
        </div>
    );
}

/** One guest on a cottage card: name, dates and guests, a dot for their state, and the action that fits. */
function Stay({ b, date, today, leaving = false, children }) {
    const status = stayStatus(b);
    const overdueIn = b.status !== 'checked_in' && b.check_in < today && !leaving;
    const overdueOut = b.status === 'checked_in' && b.check_out <= today;
    const note = leaving
        ? b.status !== 'checked_in'
            ? `left ${short(b.check_out)}`
            : b.check_out === today
              ? 'leaves today'
              : `was due out ${short(b.check_out)}`
        : b.check_in === date
          ? `arrives · until ${short(b.check_out)}`
          : `${short(b.check_in)} → ${short(b.check_out)}`;

    return (
        <li className={`flex items-center justify-between gap-3 px-4 py-2.5 ${leaving ? 'bg-stone-50/70' : ''}`}>
            <div className="flex min-w-0 items-start gap-2.5">
                <span
                    className={`mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full ${leaving ? 'bg-stone-300' : ROOM_STATUS[status].dot}`}
                    title={leaving ? 'Leaving' : ROOM_STATUS[status].label}
                />
                <div className="min-w-0">
                    <p className="flex items-center gap-2 text-sm font-medium text-stone-900">
                        <span className="truncate">{b.name}</span>
                        {b.source === 'booking_com' && <SourceBadge source={b.source} />}
                        {b.group_size > 1 && (
                            <span
                                className="rounded bg-forest-100 px-1.5 text-[10px] font-semibold uppercase text-forest-800"
                                title="Booked together with other cottages, on one room bill"
                            >
                                group · {b.group_size}
                            </span>
                        )}
                        {b.status === 'pending' && <span className="text-[10px] font-semibold uppercase text-amber-700">pending</span>}
                    </p>
                    <p className={`text-xs ${overdueIn || (overdueOut && !leaving) ? 'font-medium text-amber-700' : 'text-stone-500'}`}>
                        {overdueIn ? `was due ${short(b.check_in)}` : note} · {b.guests} {b.guests === 1 ? 'guest' : 'guests'}
                    </p>
                </div>
            </div>
            <div className="flex shrink-0 items-center gap-2">{children}</div>
        </li>
    );
}
