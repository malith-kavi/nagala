import { FileDown, Loader2 } from 'lucide-react';
import { useState } from 'react';

/**
 * Downloads a bill as an A4 PDF: a plain link, so the browser saves (or on a phone, opens) the
 * file. `href` is admin.pos.folio.pdf or admin.pos.bills.pdf. The PDF is made on the server and
 * can take a few seconds on a slow connection, so the button shows it is working meanwhile.
 * With `iconOnly` it is a small icon for a table row.
 */
export default function PdfButton({ href, label = 'Download PDF', iconOnly = false, className }) {
    const [busy, setBusy] = useState(false);

    const start = (e) => {
        e.stopPropagation(); // rows in the bill lists open the bill on click
        setBusy(true);
        setTimeout(() => setBusy(false), 4000);
    };

    const Icon = busy ? Loader2 : FileDown;
    const icon = <Icon className={`h-4 w-4 ${busy ? 'animate-spin' : ''}`} />;

    if (iconOnly) {
        return (
            <a
                href={href}
                download
                onClick={start}
                className={className ?? 'inline-flex rounded-md p-1.5 text-stone-500 hover:bg-stone-100 hover:text-forest-700'}
                aria-label={label}
                title={label}
            >
                {icon}
            </a>
        );
    }

    return (
        <a href={href} download onClick={start} className={className ?? 'btn-primary px-4 py-2'}>
            {icon} <span>{busy ? 'Preparing…' : label}</span>
        </a>
    );
}
