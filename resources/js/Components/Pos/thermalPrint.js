import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

/*
 * Printing to the 80 mm USB thermal printer.
 *
 * Slips are server pages (resources/views/pos/print) laid out for an 80 mm roll. They print
 * through the browser, so the till PC needs the printer's own Windows driver, with the thermal
 * printer as the default printer. Edge then shows its print dialog; started with
 * --kiosk-printing it prints straight away without one.
 */

const AUTO_PRINT_KEY = 'pos-auto-print';

/**
 * Whether this till prints by itself after a sale or checkout. On unless turned off here.
 * Callers also check the page's posPrinting prop: printing can be off for the whole POS.
 */
export const autoPrintEnabled = () => {
    try {
        return localStorage.getItem(AUTO_PRINT_KEY) !== 'off';
    } catch {
        return true;
    }
};

export const setAutoPrintEnabled = (on) => {
    try {
        localStorage.setItem(AUTO_PRINT_KEY, on ? 'on' : 'off');
    } catch {
        // Private mode: the choice lasts for this page only.
    }
};

export const PRINT_FAILED = 'The bill could not be loaded for printing. Reload the page (you may need to log in again) and try once more.';

/**
 * Print the slip already loaded in a frame. Resolves false if the frame holds something else,
 * such as the login page after the session ran out, so that is never printed instead.
 */
export const printFrame = (frame) =>
    new Promise((resolve) => {
        const win = frame?.contentWindow;
        let doc;
        try {
            doc = win?.document;
        } catch {
            doc = null;
        }
        if (!doc?.querySelector('.slip')) {
            resolve(false);
            return;
        }

        let finished = false;
        const done = () => {
            if (finished) return;
            finished = true;
            resolve(true);
        };
        win.addEventListener('afterprint', done, { once: true });
        win.focus();
        win.print();
        // print() blocks until the dialog closes, but afterprint is not always fired for frames.
        setTimeout(done, 0);
    });

let hiddenFrame = null;

/** Load a slip in a hidden frame and print it, without leaving the page. */
export const printThermal = (url) =>
    new Promise((resolve) => {
        hiddenFrame?.remove();

        const frame = document.createElement('iframe');
        frame.setAttribute('aria-hidden', 'true');
        frame.tabIndex = -1;
        // Off screen, not display:none: a frame that is not laid out can print blank.
        Object.assign(frame.style, { position: 'fixed', left: '-10000px', top: '0', width: '80mm', height: '100px', border: '0' });
        frame.onload = () => printFrame(frame).then(resolve);
        frame.onerror = () => resolve(false);
        frame.src = url;
        document.body.appendChild(frame);
        hiddenFrame = frame;
    });

/**
 * Calls onPrint once when the page was opened with ?print=1 (a sale or checkout redirects there),
 * then takes the flag off the address, so a reload or the back button does not print again.
 * Reads Inertia's page URL, which is current even when a post lands back on the same page.
 */
export function usePrintRequest(onPrint) {
    const { url } = usePage();
    const handled = useRef(null);
    const callback = useRef(onPrint);
    callback.current = onPrint;

    useEffect(() => {
        const current = new URL(url, window.location.origin);
        if (current.searchParams.get('print') !== '1' || handled.current === url) return;
        handled.current = url;

        current.searchParams.delete('print');
        // A client-side visit, so Inertia's saved history entry loses the flag too.
        router.replace({ url: current.pathname + current.search + current.hash, preserveState: true, preserveScroll: true });
        callback.current?.();
    }, [url]);
}
