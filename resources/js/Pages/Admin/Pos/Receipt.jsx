import PdfButton from '@/Components/Pos/PdfButton';
import { autoPrintEnabled, PRINT_FAILED, printFrame, setAutoPrintEnabled, usePrintRequest } from '@/Components/Pos/thermalPrint';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatLKR } from '@/lib/format';
import { Link, usePage } from '@inertiajs/react';
import { Loader2, Plus, Printer } from 'lucide-react';
import { useRef, useState } from 'react';

/**
 * After a sale: the 80 mm slip exactly as it prints, sent to the thermal printer as soon as it
 * loads (unless this till has automatic printing off), and again with Print for a copy.
 * While printing is off for the POS, the bill is downloaded as a PDF instead.
 */
export default function Receipt({ bill }) {
    const { posPrinting } = usePage().props;
    const frame = useRef(null);
    // Auto-print waits for both the sale's print request and the slip to finish loading.
    const wanted = useRef(false);
    const loaded = useRef(false);
    const [auto, setAuto] = useState(autoPrintEnabled);
    const [busy, setBusy] = useState(false);
    const [height, setHeight] = useState(480);
    const change = bill.payments.reduce((t, p) => t + (p.change || 0), 0);

    const print = async () => {
        setBusy(true);
        const ok = await printFrame(frame.current);
        setBusy(false);
        if (!ok) window.alert(PRINT_FAILED);
    };

    const autoPrint = () => {
        if (!wanted.current || !loaded.current) return;
        wanted.current = false;
        if (posPrinting && autoPrintEnabled()) print();
    };

    usePrintRequest(() => {
        wanted.current = true;
        autoPrint();
    });

    const onLoad = () => {
        const doc = frame.current?.contentDocument;
        if (doc) setHeight(doc.documentElement.scrollHeight);
        loaded.current = true;
        autoPrint();
    };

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
                    {posPrinting ? (
                        <button type="button" onClick={print} disabled={busy} className="btn-primary px-4 py-2">
                            {busy ? <Loader2 className="h-4 w-4 animate-spin" /> : <Printer className="h-4 w-4" />} Print
                        </button>
                    ) : (
                        <PdfButton href={route('admin.pos.bills.pdf', bill.id)} />
                    )}
                </>
            }
        >
            <div className="mx-auto max-w-[80mm] space-y-4">
                {change > 0 && <p className="rounded-lg bg-forest-700 p-3 text-center text-lg font-bold text-white">Change to give: {formatLKR(change)}</p>}

                <iframe
                    ref={frame}
                    src={route('admin.pos.bills.print', bill.id)}
                    title={`Receipt ${bill.number}`}
                    onLoad={onLoad}
                    style={{ height }}
                    className="block w-[80mm] max-w-full bg-white shadow-sm ring-1 ring-stone-200"
                />

                {posPrinting && (
                <label className="flex items-center gap-2 text-sm text-stone-600">
                    <input
                        type="checkbox"
                        className="rounded border-stone-300 text-forest-700"
                        checked={auto}
                        onChange={(e) => {
                            setAuto(e.target.checked);
                            setAutoPrintEnabled(e.target.checked);
                        }}
                    />
                    Print automatically after each sale and checkout on this till
                </label>
                )}
            </div>
        </AdminLayout>
    );
}
