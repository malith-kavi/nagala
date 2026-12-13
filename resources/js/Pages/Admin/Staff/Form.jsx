import FormActions from '@/Components/Admin/FormActions';
import Field from '@/Components/Site/Field';
import AdminLayout from '@/Layouts/AdminLayout';
import { useForm } from '@inertiajs/react';

export default function StaffForm({ user }) {
    const { data, setData, post, put, processing, errors } = useForm({
        name: user?.name ?? '',
        email: user?.email ?? '',
        role: user ? (user.is_admin ? 'admin' : 'cashier') : 'cashier',
        password: '',
        password_confirmation: '',
    });

    const submit = (e) => {
        e.preventDefault();
        user ? put(route('admin.staff.update', user.id)) : post(route('admin.staff.store'));
    };

    return (
        <AdminLayout title={user ? `Edit ${user.name}` : 'Add staff account'}>
            <form onSubmit={submit} className="max-w-2xl space-y-4 admin-panel p-6">
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Name *" error={errors.name}>
                        <input className="input" value={data.name} onChange={(e) => setData('name', e.target.value)} />
                    </Field>
                    <Field label="Email (used to log in) *" error={errors.email}>
                        <input type="email" className="input" value={data.email} onChange={(e) => setData('email', e.target.value)} />
                    </Field>
                </div>
                <Field label="Role *" error={errors.role}>
                    <select className="input" value={data.role} onChange={(e) => setData('role', e.target.value)}>
                        <option value="cashier">Cashier: POS only</option>
                        <option value="admin">Admin: everything</option>
                    </select>
                </Field>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field
                        label={user ? 'New password' : 'Password *'}
                        error={errors.password}
                        hint={user ? 'Leave blank to keep the current password' : 'At least 8 characters'}
                    >
                        <input
                            type="password"
                            autoComplete="new-password"
                            className="input"
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                        />
                    </Field>
                    <Field label="Confirm password" error={errors.password_confirmation}>
                        <input
                            type="password"
                            autoComplete="new-password"
                            className="input"
                            value={data.password_confirmation}
                            onChange={(e) => setData('password_confirmation', e.target.value)}
                        />
                    </Field>
                </div>
                <FormActions processing={processing} cancelHref={route('admin.staff.index')} />
            </form>
        </AdminLayout>
    );
}
