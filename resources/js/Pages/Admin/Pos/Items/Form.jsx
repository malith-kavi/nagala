import FormActions from '@/Components/Admin/FormActions';
import ImageInput from '@/Components/Admin/ImageInput';
import Field from '@/Components/Site/Field';
import AdminLayout from '@/Layouts/AdminLayout';
import { useForm } from '@inertiajs/react';

export default function ItemForm({ item, categories, defaultCategory }) {
    const { data, setData, post, processing, errors } = useForm({
        _method: item ? 'put' : 'post',
        pos_category_id: item?.pos_category_id ?? defaultCategory ?? categories[0]?.id ?? '',
        name: item?.name ?? '',
        price: item?.price ?? '',
        is_active: item?.is_active ?? true,
        sort_order: item?.sort_order ?? 0,
        cover_image: null,
        remove_cover_image: false,
    });

    const submit = (e) => {
        e.preventDefault();
        // Sent as form data (with _method for updates) so the photo can go with it.
        post(item ? route('admin.pos.items.update', item.id) : route('admin.pos.items.store'), { forceFormData: true });
    };

    return (
        <AdminLayout title={item ? `Edit ${item.name}` : 'Add item'}>
            <form onSubmit={submit} className="max-w-3xl admin-panel p-6">
                <div className="grid gap-6 sm:grid-cols-[1fr_220px]">
                    <div className="space-y-4">
                        <Field label="Name *" error={errors.name}>
                            <input className="input" value={data.name} onChange={(e) => setData('name', e.target.value)} />
                        </Field>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="Category *" error={errors.pos_category_id}>
                                <select className="input" value={data.pos_category_id} onChange={(e) => setData('pos_category_id', e.target.value)}>
                                    {categories.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.name}
                                        </option>
                                    ))}
                                </select>
                            </Field>
                            <Field label="Price (LKR) *" error={errors.price}>
                                <input
                                    className="input"
                                    inputMode="numeric"
                                    value={data.price}
                                    onChange={(e) => setData('price', e.target.value.replace(/[^\d]/g, ''))}
                                />
                            </Field>
                            <Field label="Sort order" error={errors.sort_order} hint="Lower numbers show first">
                                <input
                                    type="number"
                                    min="0"
                                    className="input"
                                    value={data.sort_order}
                                    onChange={(e) => setData('sort_order', e.target.value)}
                                />
                            </Field>
                        </div>
                        <label className="flex items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                className="rounded text-forest-700"
                                checked={data.is_active}
                                onChange={(e) => setData('is_active', e.target.checked)}
                            />
                            Available on the till
                        </label>
                    </div>
                    <ImageInput
                        label="Photo"
                        currentUrl={item?.cover_image_url}
                        file={data.cover_image}
                        onFile={(f) =>
                            setData((d) => ({
                                ...d,
                                cover_image: f,
                                remove_cover_image: f ? false : d.remove_cover_image,
                            }))
                        }
                        removed={data.remove_cover_image}
                        onRemove={(v) => setData('remove_cover_image', v)}
                        error={errors.cover_image}
                        maxSide={1280}
                        sizes="220px"
                    />
                </div>
                {item && <p className="mt-4 text-xs text-stone-500">Changing the price only affects new bills; past bills keep the price they were sold at.</p>}
                <FormActions processing={processing} cancelHref={route('admin.pos.items.index')} />
            </form>
        </AdminLayout>
    );
}
