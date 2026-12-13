import { formatLKR } from '@/lib/format';
import { srcSetFor } from '@/lib/imageSrcSet';
import { Search, UtensilsCrossed } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';

/**
 * Category tabs, a search box and a grid of item buttons.
 * `quantities` (item id → count) puts a bubble on items already in the order.
 * "/" jumps to the search box, and Enter in it adds the first match.
 * Once any item has a photo, every card gets the same photo area (a placeholder where there is none),
 * so the cards stay one size and scale together with the grid columns.
 */
export default function ItemPicker({ categories, onPick, compact = false, quantities = {} }) {
    const [category, setCategory] = useState('all');
    const [query, setQuery] = useState('');
    const search = useRef(null);
    const withPhotos = useMemo(() => categories.some((c) => c.items.some((i) => i.cover_image_url)), [categories]);
    // The grid is 2 columns on phones, 3 from 640px and (unless compact) 4 from 1280px, beside the order panel.
    const sizes = compact ? '(min-width: 640px) 200px, 50vw' : '(min-width: 1280px) 220px, (min-width: 640px) 30vw, 50vw';

    const items = useMemo(() => {
        const q = query.trim().toLowerCase();
        return categories
            .filter((c) => category === 'all' || c.id === category)
            .flatMap((c) => c.items)
            .filter((item) => !q || item.name.toLowerCase().includes(q));
    }, [categories, category, query]);

    useEffect(() => {
        const onKey = (e) => {
            if (e.key !== '/' || e.metaKey || e.ctrlKey) return;
            const el = e.target;
            if (el.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName)) return;
            e.preventDefault();
            search.current?.focus();
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, []);

    const tab = (key, label) => (
        <button
            key={key}
            type="button"
            onClick={() => setCategory(key)}
            className={`shrink-0 rounded-full px-4 py-1.5 text-sm font-medium transition ${
                category === key ? 'bg-forest-700 text-white shadow-sm' : 'bg-white text-stone-700 ring-1 ring-stone-200 hover:bg-stone-50'
            }`}
        >
            {label}
        </button>
    );

    return (
        <div>
            <div className="relative">
                <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-stone-400" />
                <input
                    ref={search}
                    className="input py-2.5 pl-9 pr-10"
                    placeholder="Search items…"
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                    onKeyDown={(e) => {
                        if (e.key === 'Enter' && query.trim() && items[0]) {
                            e.preventDefault();
                            onPick(items[0]);
                            setQuery('');
                        }
                        if (e.key === 'Escape') setQuery('');
                    }}
                    aria-label="Search items"
                />
                <kbd className="pointer-events-none absolute right-3 top-1/2 hidden -translate-y-1/2 rounded border border-stone-200 px-1.5 text-[11px] text-stone-400 sm:block">
                    /
                </kbd>
            </div>
            <div className="scrollbar-none mt-3 flex gap-2 overflow-x-auto pb-1">
                {tab('all', 'All')}
                {categories.map((c) => tab(c.id, c.name))}
            </div>
            <div className={`mt-3 grid gap-2.5 ${compact ? 'grid-cols-2 sm:grid-cols-3' : 'grid-cols-2 sm:grid-cols-3 xl:grid-cols-4'}`}>
                {items.map((item) => {
                    const qty = quantities[item.id] ?? 0;
                    return (
                        <button
                            key={item.id}
                            type="button"
                            onClick={() => onPick(item)}
                            className={`relative flex flex-col overflow-hidden rounded-xl bg-white text-left shadow-sm ring-1 transition hover:shadow-md hover:ring-forest-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-forest-500 active:scale-[0.97] ${
                                qty ? 'ring-forest-500 bg-forest-50/40' : 'ring-stone-200'
                            } ${withPhotos ? '' : 'min-h-[88px]'}`}
                        >
                            {withPhotos && (
                                <span className="block aspect-[4/3] w-full bg-stone-100">
                                    {item.cover_image_url ? (
                                        <img
                                            src={item.cover_image_url}
                                            srcSet={srcSetFor(item.cover_image_url)}
                                            sizes={sizes}
                                            alt=""
                                            loading="lazy"
                                            decoding="async"
                                            className="h-full w-full object-cover"
                                        />
                                    ) : (
                                        <span className="flex h-full w-full items-center justify-center text-stone-300">
                                            <UtensilsCrossed className="h-7 w-7" />
                                        </span>
                                    )}
                                </span>
                            )}
                            <span className="flex flex-1 flex-col justify-between p-3">
                                <span className={`text-sm font-medium leading-snug text-stone-900 ${withPhotos ? 'line-clamp-2' : 'pr-6'}`}>{item.name}</span>
                                <span className="mt-1 flex items-baseline justify-between gap-2">
                                    <span className="text-sm font-semibold tabular-nums text-forest-700">{formatLKR(item.price)}</span>
                                    {item.track_stock && <StockLeft left={item.stock - qty} />}
                                </span>
                            </span>
                            {qty > 0 && (
                                <span className="absolute right-2 top-2 flex h-6 min-w-[24px] items-center justify-center rounded-full bg-forest-700 px-1.5 text-xs font-bold text-white shadow ring-2 ring-white">
                                    {qty}
                                </span>
                            )}
                        </button>
                    );
                })}
                {items.length === 0 && (
                    <p className="col-span-full rounded-lg bg-white p-6 text-center text-sm text-stone-500 ring-1 ring-stone-200">No items found.</p>
                )}
            </div>
        </div>
    );
}

/** What will be left once this order goes through. Selling past zero is allowed, so the count can be out of date. */
function StockLeft({ left }) {
    if (left <= 0) return <span className="text-xs font-semibold text-red-600">{left === 0 ? 'None left' : `${left} left`}</span>;
    return <span className={`text-xs tabular-nums ${left <= 5 ? 'font-semibold text-amber-700' : 'text-stone-500'}`}>{left} left</span>;
}
