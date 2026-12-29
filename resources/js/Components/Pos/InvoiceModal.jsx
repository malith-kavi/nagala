import { Dialog, DialogPanel, DialogTitle } from '@headlessui/react';
import { usePage } from '@inertiajs/react';
import { Printer, X } from 'lucide-react';
import InvoiceDocument from './InvoiceDocument';
import PdfButton from './PdfButton';
import PrintButton from './PrintButton';

/*
 * While the pop-up is open, printing shows only the invoice: the page behind it (#app) is left
 * out, and the dialog drops its fixed, scrolling frame so a long invoice runs onto more sheets.
 */
const PRINT_ONLY_INVOICE = `@media print {
    @page { size: A4; margin: 14mm; }
    html, body { background: #fff !important; overflow: visible !important; height: auto !important; }
    #app { display: none !important; }
}`;

/** The room bill's A4 invoice in a pop-up over the page, with its print buttons. */
export default function InvoiceModal({ show, onClose, booking, folio, stays, chargedBills, summary, methods }) {
    const { posPrinting } = usePage().props;

    return (
        <Dialog open={show} onClose={onClose} className="relative z-50 print:static">
            <style>{PRINT_ONLY_INVOICE}</style>
            <div className="fixed inset-0 bg-stone-900/60 print:hidden" aria-hidden="true" />
            <div className="fixed inset-0 overflow-y-auto print:static print:overflow-visible">
                <div className="flex min-h-full items-start justify-center p-2 sm:p-6 print:block print:p-0">
                    <DialogPanel className="w-full max-w-[calc(210mm+2rem)] rounded-lg bg-stone-100 shadow-xl print:max-w-none print:rounded-none print:bg-white print:shadow-none">
                        <header className="sticky top-0 z-10 flex flex-wrap items-center gap-2 rounded-t-lg border-b border-stone-200 bg-white px-4 py-3 print:hidden">
                            <DialogTitle className="mr-auto font-semibold text-stone-900">
                                Invoice <span className="font-mono">{folio.number}</span>
                            </DialogTitle>
                            <PrintButton
                                href={route('admin.pos.folio.print', booking.id)}
                                label="Print 80mm"
                                className="btn border border-stone-300 bg-white px-4 py-2 text-stone-700 hover:bg-stone-50"
                            />
                            {posPrinting && (
                                <button type="button" onClick={() => window.print()} className="btn-primary px-4 py-2">
                                    <Printer className="h-4 w-4" /> Print A4
                                </button>
                            )}
                            <PdfButton href={route('admin.pos.folio.pdf', booking.id)} />
                            <button type="button" onClick={onClose} className="rounded-md p-2 text-stone-500 hover:bg-stone-100" aria-label="Close">
                                <X className="h-5 w-5" />
                            </button>
                        </header>
                        <div className="p-2 sm:p-4 print:p-0">
                            <InvoiceDocument booking={booking} folio={folio} stays={stays} chargedBills={chargedBills} summary={summary} methods={methods} />
                        </div>
                    </DialogPanel>
                </div>
            </div>
        </Dialog>
    );
}
