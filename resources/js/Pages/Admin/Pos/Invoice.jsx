import InvoiceDocument from '@/Components/Pos/InvoiceDocument';
import PrintButton from '@/Components/Pos/PrintButton';
import PrintStyle from '@/Components/Pos/PrintStyle';
import AdminLayout from '@/Layouts/AdminLayout';
import { Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';

export default function Invoice({ booking, folio, chargedBills, methods }) {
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
            <InvoiceDocument booking={booking} folio={folio} chargedBills={chargedBills} methods={methods} />
        </AdminLayout>
    );
}
