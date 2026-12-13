import { Link } from '@inertiajs/react';

/** The white card every admin screen is built from. `title` and `actions` make a header row. */
export function Panel({ title, description, actions, padded = true, className = '', children }) {
    return (
        <section className={`admin-panel ${className}`}>
            {(title || actions) && (
                <header className="flex flex-wrap items-center justify-between gap-3 border-b border-stone-200 px-5 py-3.5">
                    <div className="min-w-0">
                        {title && <h2 className="font-semibold text-stone-900">{title}</h2>}
                        {description && <p className="text-xs text-stone-500">{description}</p>}
                    </div>
                    {actions && <div className="flex shrink-0 items-center gap-2">{actions}</div>}
                </header>
            )}
            {padded ? <div className="p-5">{children}</div> : children}
        </section>
    );
}

/** A friendly "nothing here" block with an optional call to action. */
export function EmptyState({ icon: Icon, title, children, action }) {
    return (
        <div className="flex flex-col items-center justify-center px-6 py-10 text-center">
            {Icon && (
                <span className="mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-stone-100 text-stone-400">
                    <Icon className="h-6 w-6" />
                </span>
            )}
            {title && <p className="font-medium text-stone-800">{title}</p>}
            {children && <p className="mt-1 max-w-sm text-sm text-stone-500">{children}</p>}
            {action && <div className="mt-4">{action}</div>}
        </div>
    );
}

const tones = {
    forest: 'bg-forest-50 text-forest-700',
    amber: 'bg-amber-50 text-amber-700',
    green: 'bg-green-50 text-green-700',
    red: 'bg-red-50 text-red-700',
    blue: 'bg-sky-50 text-sky-700',
    gold: 'bg-gold-500/15 text-gold-600',
    stone: 'bg-stone-100 text-stone-600',
};

/** A number with a label, and optionally an icon and a link. */
export function StatCard({ icon: Icon, label, value, hint, href, tone = 'forest' }) {
    const body = (
        <div className={`admin-panel flex h-full items-center gap-4 p-4 transition ${href ? 'hover:-translate-y-0.5 hover:shadow-md' : ''}`}>
            {Icon && (
                <span className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-lg ${tones[tone] ?? tones.forest}`}>
                    <Icon className="h-5 w-5" />
                </span>
            )}
            <span className="min-w-0">
                <span className="block text-xs font-medium uppercase tracking-wide text-stone-500">{label}</span>
                <span className="block truncate text-2xl font-bold tabular-nums text-stone-900">{value}</span>
                {hint && <span className="block text-xs text-stone-500">{hint}</span>}
            </span>
        </div>
    );
    return href ? (
        <Link href={href} className="block rounded-xl focus:outline-none focus-visible:ring-2 focus-visible:ring-forest-500">
            {body}
        </Link>
    ) : (
        body
    );
}

/**
 * A pill switch between a few options: `options` is [{ value, label, icon? }].
 * `size="lg"` for page-level switches such as Food | Booking.
 */
export function SegmentedControl({ options, value, onChange, size = 'md', className = '', label }) {
    const pad = size === 'lg' ? 'px-5 py-2 text-sm' : 'px-3 py-1.5 text-xs';
    return (
        <div role="tablist" aria-label={label} className={`inline-flex rounded-full bg-stone-200/70 p-1 ${className}`}>
            {options.map((o) => {
                const active = o.value === value;
                return (
                    <button
                        key={o.value}
                        type="button"
                        role="tab"
                        aria-selected={active}
                        onClick={() => onChange(o.value)}
                        className={`inline-flex items-center gap-2 rounded-full font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-forest-500 ${pad} ${
                            active ? 'bg-white text-forest-800 shadow-sm' : 'text-stone-600 hover:text-stone-900'
                        }`}
                    >
                        {o.icon && <o.icon className={size === 'lg' ? 'h-4 w-4' : 'h-3.5 w-3.5'} />}
                        {o.label}
                    </button>
                );
            })}
        </div>
    );
}
