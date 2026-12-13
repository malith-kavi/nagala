/** Paper size for the browser's print dialog: an 80 mm thermal roll or an A4 sheet. */
export default function PrintStyle({ paper }) {
    const page = paper === 'receipt' ? '@page { size: 80mm auto; margin: 0; }' : '@page { size: A4; margin: 14mm; }';
    return <style>{`@media print { ${page} html, body { background: #fff !important; } }`}</style>;
}
