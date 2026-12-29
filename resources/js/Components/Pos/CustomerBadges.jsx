/*
 * Small pieces shared by the customer list and a customer's page. Kept here, not exported from
 * the list page: a page imported by another page loses its own entry in the Vite manifest, and
 * the server then cannot load it.
 */

export const initials = (name) =>
    String(name || '?')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0].toUpperCase())
        .join('');

export function Avatar({ name, size = 'h-10 w-10 text-sm' }) {
    return (
        <span className={`flex shrink-0 items-center justify-center rounded-full bg-forest-100 font-semibold text-forest-800 ${size}`} aria-hidden="true">
            {initials(name)}
        </span>
    );
}

export function InHouse() {
    return <span className="rounded-full bg-red-100 px-2 py-0.5 text-[10px] font-semibold uppercase text-red-700">In house</span>;
}
