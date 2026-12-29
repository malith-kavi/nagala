import StatusBadge from '@/Components/Admin/StatusBadge';
import PdfButton from '@/Components/Pos/PdfButton';
import PrintButton from '@/Components/Pos/PrintButton';
import UsdRate, { Usd } from '@/Components/Pos/UsdRate';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatLKR } from '@/lib/format';
import { Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Ban, Eye } from 'lucide-react';
import { billDate } from './Index';

export default function BillShow({ bill, methods }) {
    const { auth } = usePage().props;
    const voidForm = useForm({ reason: '' });
    const canVoid = auth.user?.is_admin && ['paid', 'charged'].includes(bill.status);

    const submitVoid = (e) => {
        e.preventDefault();
        if (window.confirm(`Void bill ${bill.number}? It stays on record but no longer counts in sales.`)) {
            voidForm.patch(route('admin.pos.bills.void', bill.id), { preserveScroll: true });
        }
    };

    return (
        <AdminLayout
            title={`Bill ${bill.number}`}
            actions={
                <>
                    <Link
                        href={route('admin.pos.bills.receipt', bill.id)}
                        className="btn border border-stone-300 bg-white px-4 py-2 text-stone-700 hover:bg-stone-50"
                    >
                        <Eye className="h-4 w-4" /> Receipt
                    </Link>
                    <PrintButton href={route('admin.pos.bills.print', bill.id)} />
                    <PdfButton href={route('admin.pos.bills.pdf', bill.id)} />
                </>
            }
        >
            <Link href={route('admin.pos.bills.index')} className="mb-4 inline-flex items-center gap-1 text-sm text-forest-700 hover:underline">
                <ArrowLeft className="h-4 w-4" /> All bills
            </Link>

            <div className="grid max-w-5xl gap-6 lg:grid-cols-[1fr_320px]">
                <section className="admin-panel">
                    <header className="flex items-center justify-between border-b border-stone-200 px-5 py-3">
                        <div>
                            <h2 className="font-mono font-semibold">{bill.number}</h2>
                            <p className="text-xs text-stone-500">
                                {billDate(bill.created_at)} {bill.user && `· ${bill.user.name}`}
                            </p>
                        </div>
                        <StatusBadge status={bill.status} />
                    </header>
                    <table className="w-full text-sm">
                        <tbody className="divide-y divide-stone-100">
                            {bill.items.map((l) => (
                                <tr key={l.id}>
                                    <td className="px-5 py-2.5">
                                        {l.description}
                                        {l.list_price != null && (
                                            <span className="ml-2 text-xs text-amber-700">price changed · menu {formatLKR(l.list_price)}</span>
                                        )}
                                    </td>
                                    <td className="whitespace-nowrap px-2 py-2.5 text-right text-stone-500 sm:px-5">
                                        {l.quantity} × {formatLKR(l.unit_price)}
                                    </td>
                                    <td className="whitespace-nowrap px-5 py-2.5 text-right font-medium">{formatLKR(l.line_total)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    <dl className="ml-auto max-w-xs space-y-1 border-t border-stone-200 px-5 py-4 text-sm">
                        <div className="flex justify-between text-stone-600">
                            <dt>Subtotal</dt>
                            <dd>{formatLKR(bill.subtotal)}</dd>
                        </div>
                        {bill.service_charge_amount > 0 && (
                            <div className="flex justify-between text-stone-600">
                                <dt>Service charge ({bill.service_charge_rate}%)</dt>
                                <dd>{formatLKR(bill.service_charge_amount)}</dd>
                            </div>
                        )}
                        {bill.discount_amount > 0 && (
                            <div className="flex justify-between text-stone-600">
                                <dt>Discount{bill.discount_type === 'percent' ? ` (${bill.discount_value}%)` : ''}</dt>
                                <dd>− {formatLKR(bill.discount_amount)}</dd>
                            </div>
                        )}
                        <div className="flex justify-between border-t border-stone-200 pt-1 text-base font-bold">
                            <dt>Total</dt>
                            <dd className="text-right">
                                {formatLKR(bill.total)}
                                <Usd lkr={bill.total} rate={bill.usd_rate} className="block text-xs font-medium text-stone-500" />
                            </dd>
                        </div>
                    </dl>
                    <div className="border-t border-stone-100 px-5 py-3">
                        <UsdRate billId={bill.id} rate={bill.usd_rate} editable={bill.status !== 'void'} only={['bill', 'flash', 'errors']} />
                    </div>
                    {bill.notes && <p className="border-t border-stone-100 px-5 py-3 text-sm text-stone-600">Note: {bill.notes}</p>}
                </section>

                <div className="space-y-6">
                    <section className="admin-panel p-5 text-sm">
                        {bill.booking ? (
                            <>
                                <p className="text-xs font-semibold uppercase text-stone-500">Charged to room</p>
                                <p className="mt-1 font-medium">{bill.booking.name}</p>
                                <p className="text-stone-600">{bill.booking.cottage?.name}</p>
                                <Link
                                    href={route('admin.pos.folio.show', bill.booking.id)}
                                    className="mt-2 inline-block font-medium text-forest-700 hover:underline"
                                >
                                    Open room bill
                                </Link>
                            </>
                        ) : (
                            <>
                                <p className="text-xs font-semibold uppercase text-stone-500">Customer</p>
                                {bill.customer ? (
                                    <Link
                                        href={route('admin.pos.customers.show', bill.customer.id)}
                                        className="mt-1 block font-medium text-forest-700 hover:underline"
                                    >
                                        {bill.customer.name}
                                    </Link>
                                ) : (
                                    <p className="mt-1 text-stone-600">Walk-in</p>
                                )}
                            </>
                        )}
                    </section>

                    {bill.payments.length > 0 && (
                        <section className="admin-panel p-5">
                            <h3 className="font-semibold text-stone-900">Payments</h3>
                            <ul className="mt-2 divide-y divide-stone-100 text-sm">
                                {bill.payments.map((p) => (
                                    <li key={p.id} className="flex justify-between gap-3 py-2">
                                        <span>
                                            {methods[p.method] ?? p.method}
                                            {(p.reference || p.change > 0) && (
                                                <span className="block text-xs text-stone-500">
                                                    {p.reference ?? `received ${formatLKR(p.tendered)}, change ${formatLKR(p.change)}`}
                                                </span>
                                            )}
                                        </span>
                                        <span className="font-medium">{formatLKR(p.amount)}</span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}

                    {bill.status === 'void' && (
                        <section className="rounded-xl bg-red-50 p-5 text-sm text-red-800 ring-1 ring-red-200">
                            <p className="font-semibold">
                                Voided {billDate(bill.voided_at)}
                                {bill.voided_by && ` by ${bill.voided_by.name}`}
                            </p>
                            <p className="mt-1">{bill.void_reason}</p>
                        </section>
                    )}

                    {canVoid && (
                        <form onSubmit={submitVoid} className="space-y-2 admin-panel p-5">
                            <h3 className="font-semibold text-stone-900">Void this bill</h3>
                            <input
                                className="input"
                                placeholder="Reason (required)"
                                value={voidForm.data.reason}
                                onChange={(e) => voidForm.setData('reason', e.target.value)}
                            />
                            {voidForm.errors.reason && <p className="text-sm text-red-600">{voidForm.errors.reason}</p>}
                            <button
                                type="submit"
                                disabled={voidForm.processing || !voidForm.data.reason.trim()}
                                className="btn w-full bg-red-600 text-white hover:bg-red-700"
                            >
                                <Ban className="h-4 w-4" /> Void bill
                            </button>
                        </form>
                    )}
                </div>
            </div>
        </AdminLayout>
    );
}
