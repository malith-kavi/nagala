import Modal from '@/Components/Modal';
import Field from '@/Components/Site/Field';
import { useForm } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useEffect } from 'react';

const blank = (customer) => ({
    name: customer?.name ?? '',
    phone: customer?.phone ?? '',
    email: customer?.email ?? '',
    id_number: customer?.id_number ?? '',
    notes: customer?.notes ?? '',
});

/** Add a customer, or edit `customer`, in a pop-up form. Saving a new one opens their page. */
export default function CustomerFormModal({ show, onClose, customer = null }) {
    const { data, setData, post, put, processing, errors, clearErrors, reset } = useForm(blank(customer));

    // Start from the customer's current details each time the form opens.
    useEffect(() => {
        if (show) {
            setData(blank(customer));
            clearErrors();
        }
    }, [show]); // eslint-disable-line react-hooks/exhaustive-deps

    const close = () => !processing && onClose();

    const submit = (e) => {
        e.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onClose();
            },
        };
        customer ? put(route('admin.pos.customers.update', customer.id), options) : post(route('admin.pos.customers.store'), options);
    };

    const input = (key, label, props = {}) => (
        <Field label={label} error={errors[key]}>
            <input className="input" value={data[key]} onChange={(e) => setData(key, e.target.value)} {...props} />
        </Field>
    );

    return (
        <Modal show={show} onClose={close} maxWidth="lg">
            <form onSubmit={submit} className="space-y-4 p-6">
                <div className="flex items-center justify-between">
                    <h2 className="text-lg font-semibold text-stone-900">{customer ? `Edit ${customer.name}` : 'New customer'}</h2>
                    <button type="button" onClick={close} className="rounded-md p-1 hover:bg-stone-100" aria-label="Close">
                        <X className="h-5 w-5" />
                    </button>
                </div>
                {input('name', 'Name *', { autoFocus: true })}
                <div className="grid gap-4 sm:grid-cols-2">
                    {input('phone', 'Phone', { inputMode: 'tel' })}
                    {input('email', 'Email', { type: 'email' })}
                    {input('id_number', 'NIC / passport no.')}
                </div>
                <Field label="Notes" error={errors.notes}>
                    <textarea rows="3" className="input" value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
                </Field>
                <p className="text-xs text-stone-500">Their past stays are found from the phone number and email.</p>
                <div className="flex justify-end gap-2">
                    <button type="button" onClick={close} className="btn-secondary">
                        Cancel
                    </button>
                    <button type="submit" disabled={processing} className="btn-primary">
                        {processing ? 'Saving…' : customer ? 'Save changes' : 'Add customer'}
                    </button>
                </div>
            </form>
        </Modal>
    );
}
