import { EmptyState, SegmentedControl } from '@/Components/Admin/ui';
import Modal from '@/Components/Modal';
import WalkInForm, { SOURCE_OPTIONS } from '@/Components/Pos/WalkInForm';
import { ROOM_STATUS, StatusChip, StatusLegend, UnitDots, roomStatus } from '@/Components/Pos/roomStatus';
import { addDays, formatDate, formatLKR, nightsBetween } from '@/lib/format';
import axios from 'axios';
import { BedDouble, CalendarDays, Users } from 'lucide-react';
import { useEffect, useState } from 'react';

const short = (d) => formatDate(d, { weekday: 'short', day: 'numeric', month: 'short' });

/**
 * The New sale page's Booking tab: pick dates, see which cottages are available, reserved or booked,
 * and what they cost at the chosen rate (local or Booking.com), then tap a cottage's card to book it.
 */
export default function RoomBooking({ cottages: tonight, today, customers, methods }) {
    const [dates, setDates] = useState({ check_in: today, check_out: addDays(today, 1) });
    const [source, setSource] = useState('local');
    const [cottages, setCottages] = useState(tonight);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);
    const [picked, setPicked] = useState(null);
    const [refresh, setRefresh] = useState(0);

    const nights = nightsBetween(dates.check_in, dates.check_out);
    const isTonight = dates.check_in === today && dates.check_out === addDays(today, 1);

    // Tonight's numbers come with the page (and fresh after every booking); other dates are fetched.
    useEffect(() => {
        if (isTonight) setCottages(tonight);
    }, [tonight, isTonight]);

    useEffect(() => {
        if (isTonight && refresh === 0) return;
        if (!dates.check_in || !dates.check_out || dates.check_out <= dates.check_in) return;

        let cancelled = false;
        const timer = setTimeout(async () => {
            setLoading(true);
            setError(null);
            try {
                const res = await axios.get(route('admin.pos.rooms.availability'), { params: dates });
                if (!cancelled) setCottages(res.data.cottages);
            } catch {
                if (!cancelled) setError('Could not check availability for those dates. Try again.');
            } finally {
                if (!cancelled) setLoading(false);
            }
        }, 250);
        return () => {
            cancelled = true;
            clearTimeout(timer);
        };
    }, [dates.check_in, dates.check_out, refresh]); // eslint-disable-line react-hooks/exhaustive-deps

    const setStay = (n) => setDates((d) => ({ ...d, check_out: addDays(d.check_in, n) }));
    const bookingCom = source === 'booking_com';

    return (
        <div className="space-y-5">
            <div className="admin-panel flex flex-wrap items-end gap-4 p-4">
                <label className="block">
                    <span className="label">Check-in</span>
                    <input
                        type="date"
                        className="input"
                        min={today}
                        value={dates.check_in}
                        onChange={(e) =>
                            e.target.value &&
                            setDates((d) => ({
                                check_in: e.target.value,
                                check_out: d.check_out <= e.target.value ? addDays(e.target.value, 1) : d.check_out,
                            }))
                        }
                    />
                </label>
                <label className="block">
                    <span className="label">Check-out</span>
                    <input
                        type="date"
                        className="input"
                        min={addDays(dates.check_in, 1)}
                        value={dates.check_out}
                        onChange={(e) => e.target.value && setDates((d) => ({ ...d, check_out: e.target.value }))}
                    />
                </label>
                <div className="flex gap-1.5 pb-0.5">
                    {[1, 2, 3].map((n) => (
                        <button
                            key={n}
                            type="button"
                            onClick={() => setStay(n)}
                            className={`rounded-full px-3 py-1.5 text-xs font-semibold transition ${
                                nights === n ? 'bg-forest-700 text-white' : 'bg-stone-100 text-stone-700 hover:bg-stone-200'
                            }`}
                        >
                            {n} {n === 1 ? 'night' : 'nights'}
                        </button>
                    ))}
                </div>
                <div className="ml-auto flex flex-col items-end gap-1">
                    <span className="text-[11px] font-semibold uppercase tracking-wide text-stone-500">Price</span>
                    <SegmentedControl label="Price" options={SOURCE_OPTIONS} value={source} onChange={setSource} />
                </div>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="flex items-center gap-2 text-sm text-stone-600">
                    <CalendarDays className="h-4 w-4 text-stone-400" />
                    {short(dates.check_in)} → {short(dates.check_out)} · {nights} {nights === 1 ? 'night' : 'nights'}
                    {loading && <span className="text-stone-400">· checking…</span>}
                </p>
                <StatusLegend />
            </div>
            {error && <p className="rounded-lg bg-red-50 px-4 py-2 text-sm text-red-700">{error}</p>}

            {cottages.length === 0 ? (
                <div className="admin-panel">
                    <EmptyState icon={BedDouble} title="No cottages yet">
                        Add cottages under Website → Cottages to take bookings here.
                    </EmptyState>
                </div>
            ) : (
                <div className={`grid gap-4 sm:grid-cols-2 2xl:grid-cols-3 ${loading ? 'pointer-events-none opacity-60' : ''} transition-opacity`}>
                    {cottages.map((c) => {
                        const status = roomStatus(c);
                        const full = status !== 'available';
                        const rate = bookingCom ? c.booking_com_price : c.price_per_night;
                        const total = bookingCom ? c.booking_com_quote : c.quote;
                        return (
                            <button
                                key={c.id}
                                type="button"
                                disabled={full}
                                onClick={() => setPicked(c)}
                                aria-label={full ? `${c.name}: ${ROOM_STATUS[status].label}` : `Book ${c.name}`}
                                className={`admin-panel flex flex-col border-l-4 p-4 text-left transition hover:-translate-y-0.5 hover:shadow-md hover:ring-forest-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-forest-500 active:scale-[0.99] disabled:cursor-not-allowed disabled:hover:translate-y-0 disabled:hover:shadow-sm disabled:hover:ring-stone-200 disabled:active:scale-100 ${
                                    ROOM_STATUS[status].edge
                                } ${full ? ROOM_STATUS[status].soft : ''}`}
                            >
                                <div className="flex items-start justify-between gap-3">
                                    <p className="flex min-w-0 items-center gap-2 font-semibold text-stone-900">
                                        <BedDouble className="h-4 w-4 shrink-0 text-forest-700" />
                                        <span className="truncate">{c.name}</span>
                                    </p>
                                    <StatusChip status={status}>{full ? undefined : c.units > 1 ? `${c.free} of ${c.units} free` : 'Available'}</StatusChip>
                                </div>
                                <p className="mt-1 flex items-center gap-3 text-xs text-stone-500">
                                    <span className="flex items-center gap-1">
                                        <Users className="h-3 w-3" /> Sleeps {c.max_guests}
                                    </span>
                                    <UnitDots units={c.units} free={c.free} reserved={c.reserved} booked={c.booked} />
                                    {!c.is_active && <span className="rounded bg-stone-200 px-1.5 text-[10px] text-stone-600">hidden on website</span>}
                                </p>

                                <div className="mt-4 flex items-end justify-between gap-3 border-t border-stone-100 pt-3">
                                    <span className="text-xs text-stone-500">
                                        {formatLKR(rate)} × {nights} {nights === 1 ? 'night' : 'nights'}
                                    </span>
                                    <span className={`text-lg font-bold tabular-nums ${bookingCom ? 'text-[#003580]' : 'text-stone-900'}`}>
                                        {formatLKR(total)}
                                    </span>
                                </div>
                            </button>
                        );
                    })}
                </div>
            )}

            <Modal show={!!picked} onClose={() => setPicked(null)} maxWidth="2xl">
                {picked && (
                    <div className="p-4 sm:p-6">
                        <WalkInForm
                            key={`${picked.id}-${source}-${dates.check_in}-${dates.check_out}`}
                            cottages={cottages}
                            today={today}
                            customers={customers}
                            methods={methods}
                            freeLabel="free for these dates"
                            initial={{ cottage_id: picked.id, ...dates, source }}
                            onDone={() => {
                                setPicked(null);
                                setRefresh((r) => r + 1);
                            }}
                            onCancel={() => setPicked(null)}
                        />
                    </div>
                )}
            </Modal>
        </div>
    );
}
