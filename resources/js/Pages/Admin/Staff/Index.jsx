import DeleteButton from '@/Components/Admin/DeleteButton';
import AdminLayout from '@/Layouts/AdminLayout';
import { Link, usePage } from '@inertiajs/react';
import { Pencil, Plus } from 'lucide-react';

export default function StaffIndex({ users }) {
    const { auth } = usePage().props;

    return (
        <AdminLayout
            title="Staff accounts"
            actions={
                <Link href={route('admin.staff.create')} className="btn-primary px-4 py-2">
                    <Plus className="h-4 w-4" /> Add account
                </Link>
            }
        >
            <p className="mb-4 max-w-2xl text-sm text-stone-600">
                <strong>Admins</strong> can use everything. <strong>Cashiers</strong> can only use the POS: sales, bills, rooms and customers. They can't change
                items, prices, reports, the website or staff accounts.
            </p>
            <div className="max-w-3xl overflow-hidden admin-panel">
                <ul className="divide-y divide-stone-100">
                    {users.map((u) => (
                        <li key={u.id} className="flex items-center justify-between gap-3 px-4 py-3">
                            <div className="min-w-0">
                                <p className="font-medium text-stone-900">
                                    {u.name} {u.id === auth.user.id && <span className="text-xs font-normal text-stone-500">(you)</span>}
                                </p>
                                <p className="text-sm text-stone-500">{u.email}</p>
                            </div>
                            <div className="flex items-center gap-2">
                                <span
                                    className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${u.is_admin ? 'bg-forest-100 text-forest-800' : 'bg-sky-100 text-sky-800'}`}
                                >
                                    {u.is_admin ? 'Admin' : 'Cashier'}
                                </span>
                                <Link
                                    href={route('admin.staff.edit', u.id)}
                                    className="rounded-md p-1.5 text-forest-700 hover:bg-forest-50"
                                    aria-label={`Edit ${u.name}`}
                                >
                                    <Pencil className="h-4 w-4" />
                                </Link>
                                {u.id !== auth.user.id && <DeleteButton href={route('admin.staff.destroy', u.id)} confirm={`Delete ${u.name}'s account?`} />}
                            </div>
                        </li>
                    ))}
                </ul>
            </div>
        </AdminLayout>
    );
}
