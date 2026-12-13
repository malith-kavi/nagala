/** Where a booking came from: Booking.com (blue) or a local/direct booking (neutral). */
export default function SourceBadge({ source, reference, className = '' }) {
    const bookingCom = source === 'booking_com';
    return (
        <span
            className={`inline-flex items-center gap-1 whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-semibold ${
                bookingCom ? 'bg-[#003580]/10 text-[#003580]' : 'bg-stone-100 text-stone-600'
            } ${className}`}
            title={bookingCom && reference ? `Booking.com ref ${reference}` : undefined}
        >
            {bookingCom ? 'Booking.com' : 'Local'}
        </span>
    );
}

export const sourceLabel = (source) => (source === 'booking_com' ? 'Booking.com' : 'Local');
