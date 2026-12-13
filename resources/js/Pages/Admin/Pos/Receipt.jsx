import StatusBadge from '@/Components/Admin/StatusBadge';
import PrintStyle from '@/Components/Pos/PrintStyle';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatLKR } from '@/lib/format';
import { Link, usePage } from '@inertiajs/react';
import { Plus, Printer } from 'lucide-react';

const dateTime = (value) => new Date(value).toLocaleString('en-GB', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });

export default function Receipt({ bill, methods }) {
    const { settings } = usePage().props;
    const change = bill.payments.reduce((t, p) => t + (p.change || 0), 0);

    return (
        <AdminLayout
            title={`Receipt ${bill.number}`}
            actions={
                <>
                    <Link href={route('admin.pos.bills.show', bill.id)} className="hidden text-sm font-medium text-forest-700 hover:underline sm:inline">
                        Bill details
                    </Link>
                    <Link href={route('admin.pos.sale')} className="btn border border-stone-300 bg-white px-4 py-2 text-stone-700 hover:bg-stone-50">
                        <Plus className="h-4 w-4" /> New sale
                    </Link>
                    <button type="button" onClick={() => window.print()} className="btn-primary px-4 py-2">
                        <Printer className="h-4 w-4" /> Print
                    </button>
                </>
            }
        >
            <PrintStyle paper="receipt" />
            {change > 0 && (
                <p className="mx-auto mb-4 max-w-[80mm] rounded-lg bg-forest-700 p-3 text-center text-lg font-bold text-white print:hidden">
                    Change to give: {formatLKR(change)}
                </p>
            )}
            <div className="mx-auto w-[80mm] bg-white px-[4mm] py-[5mm] font-mono text-[12px] leading-snug text-black shadow-sm ring-1 ring-stone-200 print:shadow-none print:ring-0">
                <div className="text-center">
                    <p className="text-[15px] font-bold">{settings.site_name}</p>
                    {settings.address && <p>{settings.address}</p>}
                    {settings.phone && <p>Tel: {settings.phone}</p>}
                </div>
                <hr className="my-2 border-dashed border-black" />
                <div className="flex justify-between">
                    <span>Bill {bill.number}</span>
                    <span className="print:hidden">
                        <StatusBadge status={bill.status} />
                    </span>
                </div>
                <p>{dateTime(bill.created_at)}</p>
                {bill.user && <p>Cashier: {bill.user.name}</p>}
                {bill.customer && <p>Customer: {bill.customer.name}</p>}
                {bill.booking && (
                    <p>
                        Room: {bill.booking.cottage?.name} · {bill.booking.name} ({bill.booking.reference})
                    </p>
                )}
                {bill.notes && <p>Note: {bill.notes}</p>}
                <hr className="my-2 border-dashed border-black" />

                <table className="w-full">
                    <tbody>
                        {bill.items.map((line) => (
                            <tr key={line.id} className="align-top">
                                <td className="pr-1">
                                    {line.description}
                                    <br />
                                    <span className="text-[11px]">
                                        {line.quantity} × {line.unit_price.toLocaleString('en-LK')}
                                    </span>
                                </td>
                                <td className="whitespace-nowrap text-right">{line.line_total.toLocaleString('en-LK')}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                <hr className="my-2 border-dashed border-black" />

                <Row label="Subtotal" value={bill.subtotal} />
                {bill.discount_amount > 0 && (
                    <Row label={`Discount${bill.discount_type === 'percent' ? ` (${bill.discount_value}%)` : ''}`} value={-bill.discount_amount} />
                )}
                <Row label="TOTAL (LKR)" value={bill.total} bold />

                {bill.payments.length > 0 && (
                    <>
                        <hr className="my-2 border-dashed border-black" />
                        {bill.payments.map((p) => (
                            <div key={p.id}>
                                <Row label={methods[p.method] ?? p.method} value={p.amount} />
                                {p.tendered ? <Row label="  Received" value={p.tendered} /> : null}
                                {p.change > 0 ? <Row label="  Change" value={p.change} /> : null}
                                {p.reference ? <p className="text-[11px]">Ref: {p.reference}</p> : null}
                            </div>
                        ))}
                    </>
                )}
                {bill.status === 'charged' || bill.status === 'settled' ? <p className="mt-2 text-center font-bold">CHARGED TO ROOM</p> : null}
                {bill.status === 'void' && <p className="mt-2 text-center text-[15px] font-bold">*** VOID ***</p>}

                <hr className="my-2 border-dashed border-black" />
                <p className="text-center">Thank you! Come again.</p>
            </div>
        </AdminLayout>
    );
}

function Row({ label, value, bold }) {
    return (
        <div className={`flex justify-between gap-2 ${bold ? 'text-[14px] font-bold' : ''}`}>
            <span className="whitespace-pre">{label}</span>
            <span>
                {value < 0 ? '-' : ''}
                {Math.abs(value).toLocaleString('en-LK')}
            </span>
        </div>
    );
}
