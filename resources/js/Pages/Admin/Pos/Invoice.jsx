import ApplicationLogo from '@/Components/ApplicationLogo';
import PrintStyle from '@/Components/Pos/PrintStyle';
import { SocialIcon } from '@/Components/Site/SocialIcons';
import PrintButton from '@/Components/Pos/PrintButton';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatDate, formatLKR } from '@/lib/format';
import { Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Phone, Printer } from 'lucide-react';

export default function Invoice({ booking, folio, chargedBills, methods }) {
    const { settings } = usePage().props;
    const lines = [
        ...folio.items.filter((l) => l.kind === 'room'),
        ...chargedBills.map((b) => ({
            id: `b${b.id}`,
            description: `Restaurant bill ${b.number} (${formatDate(b.created_at)})`,
            quantity: 1,
            unit_price: b.total,
            line_total: b.total,
        })),
        ...folio.items.filter((l) => l.kind !== 'room'),
    ];

    return (
        <AdminLayout
            title={`Invoice ${folio.number}`}
            actions={
                <>
                    <Link
                        href={route('admin.pos.folio.show', booking.id)}
                        className="btn border border-stone-300 bg-white px-4 py-2 text-stone-700 hover:bg-stone-50"
                    >
                        <ArrowLeft className="h-4 w-4" /> Room bill
                    </Link>
                    <PrintButton
                        href={route('admin.pos.folio.print', booking.id)}
                        label="Print 80mm"
                        className="btn border border-stone-300 bg-white px-4 py-2 text-stone-700 hover:bg-stone-50"
                    />
                    <button type="button" onClick={() => window.print()} className="btn-primary px-4 py-2">
                        <Printer className="h-4 w-4" /> Print A4
                    </button>
                </>
            }
        >
            <PrintStyle paper="a4" />
            <div className="mx-auto max-w-[210mm] bg-white p-10 text-sm text-stone-900 shadow-sm ring-1 ring-stone-200 print:max-w-none print:p-0 print:shadow-none print:ring-0">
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

                <section className="grid grid-cols-2 gap-6 py-6">
                    <div>
                        <p className="text-xs font-semibold uppercase text-stone-500">Guest</p>
                        <p className="font-medium">{booking.name}</p>
                        <p className="text-stone-600">{booking.phone}</p>
                        {booking.email && <p className="text-stone-600">{booking.email}</p>}
                    </div>
                    <div>
                        <p className="text-xs font-semibold uppercase text-stone-500">Stay</p>
                        <p className="font-medium">
                            {booking.cottage?.name}
                            {booking.package ? ` · ${booking.package.name}` : ''}
                        </p>
                        <p className="text-stone-600">
                            {formatDate(booking.check_in)} – {formatDate(booking.check_out)} · {booking.nights} {booking.nights === 1 ? 'night' : 'nights'} ·{' '}
                            {booking.guests} {booking.guests === 1 ? 'guest' : 'guests'}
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
                                <td className="py-2">{l.description}</td>
                                <td className="py-2 text-right">{l.quantity}</td>
                                <td className="py-2 text-right">{l.unit_price.toLocaleString('en-LK')}</td>
                                <td className="py-2 text-right">{l.line_total.toLocaleString('en-LK')}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>

                <div className="ml-auto mt-4 w-72 space-y-1">
                    <Line label="Subtotal" value={formatLKR(folio.subtotal)} />
                    {folio.discount_amount > 0 && (
                        <Line
                            label={`Discount${folio.discount_type === 'percent' ? ` (${folio.discount_value}%)` : ''}`}
                            value={`− ${formatLKR(folio.discount_amount)}`}
                        />
                    )}
                    {folio.service_charge_amount > 0 && (
                        <Line label={`Service charge (${folio.service_charge_rate}%)`} value={formatLKR(folio.service_charge_amount)} />
                    )}
                    <Line label="Total" value={formatLKR(folio.total)} bold />
                    {folio.payments.map((p) => (
                        <Line
                            key={p.id}
                            label={`Paid · ${methods[p.method] ?? p.method} · ${formatDate(p.created_at, { day: 'numeric', month: 'short' })}`}
                            value={`− ${formatLKR(p.amount)}`}
                        />
                    ))}
                    <Line label="Balance due" value={formatLKR(folio.balance)} bold />
                </div>

                {settings.bill_bank_details && (
                    <section className="mt-10 w-72 break-inside-avoid rounded border border-stone-300 p-3">
                        <p className="text-xs font-semibold uppercase text-stone-500">Bank details</p>
                        <p className="mt-1 whitespace-pre-line leading-snug">{settings.bill_bank_details}</p>
                    </section>
                )}

                <p className="mt-12 text-center text-stone-500">Thank you for staying with us.</p>
            </div>
        </AdminLayout>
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
