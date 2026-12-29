import { usePage } from '@inertiajs/react';
import { Loader2, Printer } from 'lucide-react';
import { useState } from 'react';
import { PRINT_FAILED, printThermal } from './thermalPrint';

/**
 * Sends a bill's 80 mm slip to the thermal printer without leaving the page.
 * `href` is a slip route: admin.pos.bills.print or admin.pos.folio.print.
 * With `iconOnly` it is a small icon for a table row.
 * Shows nothing while printing is turned off (POS_PRINTING): bills are downloaded as PDFs instead.
 */
export default function PrintButton({ href, label = 'Print', iconOnly = false, className }) {
    const { posPrinting } = usePage().props;
    const [busy, setBusy] = useState(false);

    if (!posPrinting) return null;

    const print = async (e) => {
        e.preventDefault();
        e.stopPropagation(); // rows in the bill lists open the bill on click
        if (busy) return;
        setBusy(true);
        const ok = await printThermal(href);
        setBusy(false);
        if (!ok) window.alert(PRINT_FAILED);
    };

    const Icon = busy ? Loader2 : Printer;
    const icon = <Icon className={`h-4 w-4 ${busy ? 'animate-spin' : ''}`} />;

    if (iconOnly) {
        return (
            <button
                type="button"
                onClick={print}
                disabled={busy}
                className={className ?? 'rounded-md p-1.5 text-stone-500 hover:bg-stone-100 hover:text-forest-700'}
                aria-label={label}
                title={label}
            >
                {icon}
            </button>
        );
    }

    return (
        <button type="button" onClick={print} disabled={busy} className={className ?? 'btn-primary px-4 py-2'}>
            {icon} {busy ? 'Printing…' : label}
        </button>
    );
}
