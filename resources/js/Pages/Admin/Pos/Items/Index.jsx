import DeleteButton from '@/Components/Admin/DeleteButton';
import AdminLayout from '@/Layouts/AdminLayout';
import { formatLKR } from '@/lib/format';
import { Link, router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Check, Eye, EyeOff, Pencil, Plus, X } from 'lucide-react';
import { useState } from 'react';
import { srcSetFor } from '@/lib/imageSrcSet';

export default function ItemsIndex({ categories }) {
    const newCategory = useForm({ name: '' });

    const addCategory = (e) => {
        e.preventDefault();
        newCategory.post(route('admin.pos.categories.store'), {
            preserveScroll: true,
            onSuccess: () => newCategory.reset(),
        });
    };

    const move = (index, dir) => {
        const ids = categories.map((c) => c.id);
        const j = index + dir;
        if (j < 0 || j >= ids.length) return;
        [ids[index], ids[j]] = [ids[j], ids[index]];
        router.put(route('admin.pos.categories.reorder'), { ids }, { preserveScroll: true });
    };

    return (
        <AdminLayout
            title="Items"
            actions={
                <Link href={route('admin.pos.items.create')} className="btn-primary px-4 py-2">
                    <Plus className="h-4 w-4" /> Add item
                </Link>
            }
        >
            <form onSubmit={addCategory} className="mb-6 flex max-w-md items-start gap-2">
                <div className="flex-1">
                    <input
                        className="input"
                        placeholder="New category, e.g. Desserts"
                        value={newCategory.data.name}
                        onChange={(e) => newCategory.setData('name', e.target.value)}
                    />
                    {newCategory.errors.name && <p className="mt-1 text-sm text-red-600">{newCategory.errors.name}</p>}
                </div>
                <button
                    type="submit"
                    disabled={newCategory.processing || !newCategory.data.name.trim()}
                    className="btn border border-forest-700 px-4 text-forest-700 hover:bg-forest-50"
                >
                    <Plus className="h-4 w-4" /> Category
                </button>
            </form>

            <div className="grid gap-5 xl:grid-cols-2">
                {categories.map((cat, i) => (
                    <Category key={cat.id} category={cat} first={i === 0} last={i === categories.length - 1} onMove={(dir) => move(i, dir)} />
                ))}
            </div>
        </AdminLayout>
    );
}

function Category({ category, first, last, onMove }) {
    const [editing, setEditing] = useState(false);
    const [name, setName] = useState(category.name);

    const save = (e) => {
        e.preventDefault();
        router.put(route('admin.pos.categories.update', category.id), { name }, { preserveScroll: true, onSuccess: () => setEditing(false) });
    };
    const toggle = () => router.put(route('admin.pos.categories.update', category.id), { is_active: !category.is_active }, { preserveScroll: true });

    return (
        <section className={`admin-panel ${category.is_active ? '' : 'opacity-70'}`}>
            <header className="flex items-center gap-2 border-b border-stone-200 px-4 py-3">
                {editing ? (
                    <form onSubmit={save} className="flex flex-1 items-center gap-1">
                        <input className="input py-1" value={name} onChange={(e) => setName(e.target.value)} autoFocus />
                        <button type="submit" className="rounded-md p-1.5 text-forest-700 hover:bg-forest-50" aria-label="Save name">
                            <Check className="h-4 w-4" />
                        </button>
                        <button type="button" onClick={() => setEditing(false)} className="rounded-md p-1.5 hover:bg-stone-100" aria-label="Cancel">
                            <X className="h-4 w-4" />
                        </button>
                    </form>
                ) : (
                    <h2 className="flex-1 font-semibold text-stone-900">
                        {category.name}
                        {!category.is_active && <span className="ml-2 rounded bg-stone-200 px-1.5 text-xs font-normal text-stone-600">hidden from till</span>}
                    </h2>
                )}
                <div className="flex shrink-0 items-center">
                    <button
                        type="button"
                        disabled={first}
                        onClick={() => onMove(-1)}
                        className="rounded-md p-1.5 hover:bg-stone-100 disabled:opacity-30"
                        aria-label="Move up"
                    >
                        <ArrowUp className="h-4 w-4" />
                    </button>
                    <button
                        type="button"
                        disabled={last}
                        onClick={() => onMove(1)}
                        className="rounded-md p-1.5 hover:bg-stone-100 disabled:opacity-30"
                        aria-label="Move down"
                    >
                        <ArrowDown className="h-4 w-4" />
                    </button>
                    <button type="button" onClick={() => setEditing(true)} className="rounded-md p-1.5 text-forest-700 hover:bg-forest-50" aria-label="Rename">
                        <Pencil className="h-4 w-4" />
                    </button>
                    <button
                        type="button"
                        onClick={toggle}
                        className="rounded-md p-1.5 hover:bg-stone-100"
                        aria-label={category.is_active ? 'Hide from till' : 'Show on till'}
                        title={category.is_active ? 'Hide from till' : 'Show on till'}
                    >
                        {category.is_active ? <Eye className="h-4 w-4" /> : <EyeOff className="h-4 w-4" />}
                    </button>
                    <DeleteButton href={route('admin.pos.categories.destroy', category.id)} confirm={`Delete the "${category.name}" category?`} />
                </div>
            </header>
            <ul className="divide-y divide-stone-100">
                {category.items.map((item) => (
                    <li key={item.id} className="flex items-center justify-between gap-3 px-4 py-2.5">
                        <span className="flex min-w-0 items-center gap-3">
                            {item.cover_image_url ? (
                                <img
                                    src={item.cover_image_url}
                                    srcSet={srcSetFor(item.cover_image_url)}
                                    sizes="48px"
                                    alt=""
                                    loading="lazy"
                                    className="h-9 w-12 shrink-0 rounded object-cover"
                                />
                            ) : (
                                <span className="h-9 w-12 shrink-0 rounded bg-stone-100" />
                            )}
                            <span className={`truncate text-sm ${item.is_active ? 'text-stone-900' : 'text-stone-400 line-through'}`}>{item.name}</span>
                        </span>
                        <div className="flex items-center gap-1">
                            {item.track_stock && (
                                <span
                                    className={`rounded px-1.5 py-0.5 text-xs font-medium tabular-nums ${item.stock > 0 ? 'bg-forest-50 text-forest-800' : 'bg-red-50 text-red-700'}`}
                                    title="In stock"
                                >
                                    {item.stock} in stock
                                </span>
                            )}
                            <span className="mx-2 text-sm font-semibold">{formatLKR(item.price)}</span>
                            <Link
                                href={route('admin.pos.items.edit', item.id)}
                                className="rounded-md p-1.5 text-forest-700 hover:bg-forest-50"
                                aria-label={`Edit ${item.name}`}
                            >
                                <Pencil className="h-4 w-4" />
                            </Link>
                            <DeleteButton href={route('admin.pos.items.destroy', item.id)} confirm={`Delete "${item.name}"? Past bills keep it.`} />
                        </div>
                    </li>
                ))}
                <li className="px-4 py-2.5">
                    <Link
                        href={route('admin.pos.items.create', {
                            category: category.id,
                        })}
                        className="inline-flex items-center gap-1 text-sm font-medium text-forest-700 hover:underline"
                    >
                        <Plus className="h-4 w-4" /> Add to {category.name}
                    </Link>
                </li>
            </ul>
        </section>
    );
}
