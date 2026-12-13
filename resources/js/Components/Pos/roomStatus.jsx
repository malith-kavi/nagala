/**
 * One colour per room state, shared by the Rooms page and the New sale page's Booking tab:
 *   available  a unit is free
 *   reserved   taken by a booking whose guest hasn't checked in yet (pending or confirmed)
 *   booked     taken by a guest who is checked in
 */
export const ROOM_STATUS = {
    available: {
        label: 'Available',
        chip: 'bg-green-100 text-green-800',
        dot: 'bg-green-500',
        edge: 'border-l-green-500',
        soft: 'bg-green-50',
    },
    reserved: {
        label: 'Reserved',
        chip: 'bg-amber-100 text-amber-800',
        dot: 'bg-amber-400',
        edge: 'border-l-amber-400',
        soft: 'bg-amber-50',
    },
    booked: {
        label: 'Booked',
        chip: 'bg-red-100 text-red-700',
        dot: 'bg-red-500',
        edge: 'border-l-red-500',
        soft: 'bg-red-50',
    },
};

/** A cottage is available while any unit is free; when full, booked if a guest is in, otherwise reserved. */
export const roomStatus = ({ free, booked }) => (free > 0 ? 'available' : booked > 0 ? 'booked' : 'reserved');

/** The state of one booking. */
export const stayStatus = (booking) => (booking.status === 'checked_in' ? 'booked' : 'reserved');

export function StatusChip({ status, children }) {
    const s = ROOM_STATUS[status];
    return (
        <span className={`inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold ${s.chip}`}>
            <span className={`h-2 w-2 rounded-full ${s.dot}`} aria-hidden="true" />
            {children ?? s.label}
        </span>
    );
}

/** A dot per unit, coloured by its state, for cottages with more than one unit. */
export function UnitDots({ units, free, reserved = 0, booked = 0 }) {
    if (units <= 1) return null;
    const dots = [...Array(booked).fill('booked'), ...Array(reserved).fill('reserved'), ...Array(Math.max(0, free)).fill('available')].slice(0, units);
    return (
        <span className="flex items-center gap-1" aria-label={`${free} of ${units} units free`}>
            {dots.map((s, i) => (
                <span key={i} className={`h-2.5 w-2.5 rounded-full ${ROOM_STATUS[s].dot}`} />
            ))}
        </span>
    );
}

export function StatusLegend({ className = '' }) {
    return (
        <ul className={`flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-stone-600 ${className}`}>
            {Object.entries(ROOM_STATUS).map(([key, s]) => (
                <li key={key} className="flex items-center gap-1.5">
                    <span className={`h-2.5 w-2.5 rounded-full ${s.dot}`} aria-hidden="true" />
                    {s.label}
                    <span className="text-stone-400">{key === 'available' ? '· free' : key === 'reserved' ? '· not checked in' : '· guest in house'}</span>
                </li>
            ))}
        </ul>
    );
}
