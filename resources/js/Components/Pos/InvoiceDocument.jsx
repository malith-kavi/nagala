import ApplicationLogo from '@/Components/ApplicationLogo';
import { SocialIcon } from '@/Components/Site/SocialIcons';
import { formatDate, formatLKR } from '@/lib/format';
import { usePage } from '@inertiajs/react';
import { Phone } from 'lucide-react';
import { formatUSD, toUsd } from './UsdRate';

/** The room bill as an A4 invoice sheet: shown on the invoice page and in the room bill's invoice pop-up. */
export default function InvoiceDocument({ booking, folio, stays = [], chargedBills, summary, methods }) {
    const { settings } = usePage().props;
    // Every cottage on the bill: more than one when the guest booked several together.
    const cottages = stays.length ? stays.map((s) => s.cottage).filter(Boolean).join(', ') : booking.cottage?.name;
    const guests = stays.length ? stays.reduce((t, s) => t + s.guests, 0) : booking.guests;
    const lines = [
        ...folio.items.filter((l) => l.kind === 'room'),
        // Breakfasts and dinners charged to the room, item by item.
        ...chargedBills.flatMap((b) =>
            b.items.map((i) => ({ ...i, id: `m${i.id}`, date: formatDate(b.created_at, { day: 'numeric', month: 'short' }) })),
        ),
        ...folio.items.filter((l) => l.kind !== 'room'),
    ];

    return (
        <div className="mx-auto max-w-[210mm] bg-white p-5 text-sm sm:p-10 text-stone-900 shadow-sm ring-1 ring-stone-200 print:max-w-none print:p-0 print:shadow-none print:ring-0">
            <header className="flex items-start justify-between gap-6 border-b border-stone-300 pb-6">
                <div>
                    <ApplicationLogo className="mb-2 h-20" />
                    {settings.address && <p className="text-stone-600">{settings.address}</p>}
                    {(settings.bill_phones || settings.phone) && (
                        <p className="flex items-center gap-1.5 text-stone-600">
                            <Phone className="h-3.5 w-3.5" aria-label="Phone" />
                            <SocialIcon name="whatsapp" className="h-3.5 w-3.5 text-[#25D366]" />
                            <span>{settings.bill_phones || settings.phone}</span>
                        </p>
                    )}
                    {settings.email && <p className="text-stone-600">{settings.email}</p>}
                </div>
                <div className="text-right">
                    <p className="text-2xl font-bold uppercase tracking-wide">Invoice</p>
                    <p className="font-mono">{folio.number}</p>
                    <p className="text-stone-600">{formatDate(new Date().toISOString())}</p>
                    {folio.status === 'paid' ? (
                        <p className="mt-1 font-semibold text-green-700">PAID</p>
                    ) : (
                        <p className="mt-1 font-semibold text-amber-700">OPEN</p>
                    )}
                </div>
            </header>

            <section className="grid gap-6 py-6 sm:grid-cols-2">
                <div>
                    <p className="text-xs font-semibold uppercase text-stone-500">Guest</p>
                    <p className="font-medium">{booking.name}</p>
                    <p className="text-stone-600">{booking.phone}</p>
                    {booking.email && <p className="text-stone-600">{booking.email}</p>}
                </div>
                <div>
                    <p className="text-xs font-semibold uppercase text-stone-500">Stay</p>
                    <p className="font-medium">
                        {cottages}
                        {booking.package ? ` · ${booking.package.name}` : ''}
                    </p>
                    <p className="text-stone-600">
                        {formatDate(booking.check_in)} – {formatDate(booking.check_out)} · {booking.nights} {booking.nights === 1 ? 'night' : 'nights'} ·{' '}
                        {guests} {guests === 1 ? 'guest' : 'guests'}
                    </p>
                    {booking.external_reference && <p className="text-stone-600">Booking.com ref {booking.external_reference}</p>}
                </div>
            </section>

            <table className="w-full">
                <thead>
                    <tr className="border-y border-stone-300 text-left text-xs uppercase text-stone-500">
                        <th className="py-2">Description</th>
                        <th className="py-2 text-right">Qty</th>
                        <th className="py-2 text-right">Rate</th>
                        <th className="py-2 text-right">Amount (LKR)</th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-stone-100">
                    {lines.map((l) => (
                        <tr key={l.id}>
                            <td className="py-2">
                                {l.description}
                                {l.date && <span className="text-xs text-stone-500"> · {l.date}</span>}
                                {l.kind === 'room' && l.list_price > l.unit_price && (
                                    <span className="block text-xs text-stone-500">
                                        {formatLKR(l.list_price)} less discount {formatLKR(l.list_price - l.unit_price)}
                                    </span>
                                )}
                            </td>
                            <td className="py-2 text-right">{l.quantity}</td>
                            <td className="py-2 text-right">{l.unit_price.toLocaleString('en-LK')}</td>
                            <td className="py-2 text-right">{l.line_total.toLocaleString('en-LK')}</td>
                        </tr>
                    ))}
                </tbody>
            </table>

            <div className="ml-auto mt-4 w-full max-w-72 space-y-1">
                <Line label="Subtotal" value={formatLKR(summary.subtotal)} />
                {summary.service_charge_amount > 0 && (
                    <Line label={`Service charge (${summary.service_charge_rate}%, food)`} value={formatLKR(summary.service_charge_amount)} />
                )}
                {summary.discount_amount > 0 && <Line label="Discount" value={`− ${formatLKR(summary.discount_amount)}`} />}
                <Line label="Total" value={formatLKR(summary.total)} bold />
                {folio.usd_rate > 0 && <Line label={`USD at ${Number(folio.usd_rate)}`} value={formatUSD(toUsd(summary.total, folio.usd_rate))} />}
                {folio.payments.map((p) => (
                    <Line
                        key={p.id}
                        label={`${p.is_advance ? 'Advance' : 'Paid'} · ${methods[p.method] ?? p.method} · ${formatDate(p.created_at, { day: 'numeric', month: 'short' })}`}
                        value={`− ${formatLKR(p.amount)}`}
                    />
                ))}
                <Line label="Balance due" value={formatLKR(summary.balance)} bold />
                {folio.usd_rate > 0 && summary.balance > 0 && <Line label="" value={formatUSD(toUsd(summary.balance, folio.usd_rate))} />}
            </div>

            {settings.bill_bank_details && (
                <section className="mt-10 w-72 break-inside-avoid rounded border border-stone-300 p-3">
                    <p className="text-xs font-semibold uppercase text-stone-500">Bank details</p>
                    <p className="mt-1 whitespace-pre-line leading-snug">{settings.bill_bank_details}</p>
                </section>
            )}

            <p className="mt-12 text-center text-stone-500">Thank you for staying with us.</p>
        </div>
    );
}

function Line({ label, value, bold }) {
    return (
        <div className={`flex justify-between gap-4 ${bold ? 'border-t border-stone-300 pt-1 text-base font-bold' : 'text-stone-700'}`}>
            <span>{label}</span>
            <span>{value}</span>
        </div>
    );
}
